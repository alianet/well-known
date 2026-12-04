<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\Configuration;
use Alianet\WellKnown\Document\Severity;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Endpoint;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResolver;
use Alianet\WellKnown\Http\Origin;
use Alianet\WellKnown\Http\Route;
use Alianet\WellKnown\StaticPublishing\PublicationPlan;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OpenIdConfigurationTest extends TestCase
{
    private const Standard STANDARD = Standard::OpenId;
    private const string PATH = '/.well-known/openid-configuration';
    private const array FIELDS = [
        'issuer' => 'https://auth.example.com',
        'authorization_endpoint' => 'https://auth.example.com/authorize',
        'token_endpoint' => 'https://auth.example.com/token',
        'response_types_supported' => ['code'],
        'jwks_uri' => 'https://auth.example.com/keys',
        'subject_types_supported' => ['public'],
        'id_token_signing_alg_values_supported' => ['RS256'],
    ];

    /** @return iterable<string, array{ValidationProfile, string, string, bool}> */
    public static function origins(): iterable
    {
        $origins = [
            ['https://auth.example.com', 'HTTPS://AUTH.EXAMPLE.COM:443/', true],
            ['https://auth.example.com:8443', 'https://auth.example.com:8443', true],
            ['https://auth.example.com:80', 'https://auth.example.com:80', true],
            ['https://oidc.test:8443', 'https://oidc.test:8443', true],
            ['https://localhost', 'https://localhost', true],
            ['https://oidc:8443', 'https://oidc:8443', true],
            ['https://127.0.0.1:8443', 'https://127.0.0.1:8443', true],
            ['https://[::1]:8443', 'https://[::1]:8443', true],
            ['http://auth.example.com', 'http://auth.example.com:80', false],
            ['http://oidc.test:443', 'http://oidc.test:443', false],
            ['http://localhost:8080', 'http://localhost:8080', false],
            ['http://oidc:8080', 'http://oidc:8080', false],
            ['http://127.0.0.1:8080', 'http://127.0.0.1:8080', false],
            ['http://[::1]:8080', 'http://[::1]:8080', false],
        ];
        foreach (ValidationProfile::cases() as $profile) {
            foreach ($origins as [$origin, $issuer, $https]) {
                yield "$profile->value $origin" => [$profile, $origin, $issuer, $https];
            }
        }
    }

    #[DataProvider('origins')]
    public function testPublicationModes(
        ValidationProfile $profile,
        string $origin,
        string $issuer,
        bool $https,
    ): void {
        $document = self::STANDARD->provide(['issuer' => $issuer] + self::FIELDS);
        $tenantIssuer = rtrim($issuer, '/') . '/Tenant/';
        $tenant = self::STANDARD->provide(['issuer' => $tenantIssuer] + self::FIELDS);
        $config = Configuration::fromArray(['endpoints' => [
            self::STANDARD->value => ['enabled' => true] + $document->fields,
        ]]);
        $severity = $https ? null : ($profile === ValidationProfile::Strict ? Severity::Error : Severity::Warning);
        self::assertSame($origin, Origin::fromString(rtrim($issuer, '/'))->canonical());
        self::assertSame($severity, self::STANDARD->publicationOriginIssue($origin, $profile)?->severity);
        self::assertSame($severity, (self::STANDARD->validate($document, profile: $profile)->issues[0] ?? null)?->severity);

        if ($severity === Severity::Error) {
            $this->assertRejected(static fn() => PublicationPlan::fromConfiguration($config, $origin, profile: $profile));
            $this->assertRejected(static fn() => Endpoint::discovery($document, $origin, $profile));
            $this->assertRejected(static fn() => Endpoint::discovery($tenant, $origin, $profile));

            return;
        }

        $plan = PublicationPlan::fromConfiguration($config, $origin, profile: $profile);
        $endpoint = Endpoint::discovery($document, $origin, $profile);
        $resolver = new EndpointResolver([$origin => [$endpoint, Endpoint::discovery($tenant, $origin, $profile)]]);
        $result = $resolver->resolve(new EndpointContext(rtrim($issuer, '/'), 'GET', self::PATH));
        self::assertSame(200, $result?->statusCode);
        self::assertSame(['application/json'], $result->headers['Content-Type']);
        self::assertSame(['no-store'], $result->headers['Cache-Control']);
        self::assertSame(['*'], $result->headers['Access-Control-Allow-Origin']);
        $file = $plan->files[substr(self::PATH, 1)];
        self::assertSame('application/json', $file->mediaType);
        self::assertSame($file->body, $result->body);
        $decoded = json_decode($result->body, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);
        self::assertSame($issuer, $decoded['issuer']);
        $tenantResult = $resolver->resolve(new EndpointContext($origin, 'GET', '/Tenant' . self::PATH));
        self::assertSame(200, $tenantResult?->statusCode);
        self::assertSame(self::STANDARD->render($tenant, profile: $profile)->body, $tenantResult->body);
        self::assertSame(405, $resolver->resolve(new EndpointContext($origin, 'POST', self::PATH))?->statusCode);
        self::assertSame('', $resolver->resolve(new EndpointContext($origin, 'HEAD', self::PATH))?->body);
    }

    public function testMalformedAndWrongOriginsFailInBothModes(): void
    {
        $config = Configuration::fromArray(['endpoints' => [
            self::STANDARD->value => ['enabled' => true] + self::FIELDS,
        ]]);
        $document = self::STANDARD->provide(self::FIELDS);
        $invalid = [
            'https://auth.example.com:8443', 'https://other.example.com', 'http://auth.example.com',
            'https://user@auth.example.com', 'https://auth.example.com:65536', 'https://[::z]',
            'https://auth.example.com/', 'https://auth.example.com?query', 'https://auth.example.com#fragment',
            'https://127.1', 'https://auth.example.com:0', 'https://auth.example.com:0443',
            'ftp://auth.example.com', 'https://auth.example.com./',
        ];

        foreach (ValidationProfile::cases() as $profile) {
            foreach ($invalid as $origin) {
                $this->assertRejected(static fn() => PublicationPlan::fromConfiguration($config, $origin, profile: $profile));
                $this->assertRejected(static fn() => Endpoint::discovery($document, $origin, $profile));
            }
        }
    }

    public function testExactIssuerAndDiscoveryPathRemainIndependent(): void
    {
        foreach (ValidationProfile::cases() as $profile) {
            $origin = 'https://auth.example.com';
            $issuer = 'HTTPS://AUTH.EXAMPLE.COM:443/Tenant/a/';
            $document = self::STANDARD->provide(['issuer' => $issuer] + self::FIELDS);
            $resolver = new EndpointResolver([$origin => [Endpoint::discovery($document, $origin, $profile)]]);
            $path = '/Tenant/a' . self::PATH;
            $result = $resolver->resolve(new EndpointContext('https://auth.example.com:443', 'GET', $path));
            self::assertNotNull($result);
            $decoded = json_decode($result->body, true, flags: \JSON_THROW_ON_ERROR);
            self::assertIsArray($decoded);
            self::assertSame($issuer, $decoded['issuer']);
            self::assertNotSame(rtrim($issuer, '/'), $decoded['issuer']);
            self::assertNotSame($origin . '/Tenant/a/', $decoded['issuer']);
            self::assertNull($resolver->resolve(new EndpointContext($origin, 'GET', '/tenant/a' . self::PATH)));
            self::assertNull($resolver->resolve(new EndpointContext($origin, 'GET', self::PATH . '/Tenant/a')));
            self::assertNull($resolver->resolve(new EndpointContext($origin, 'GET', self::PATH)));
            self::assertNull($resolver->resolve(new EndpointContext($origin . ':8443', 'GET', $path)));
            self::assertNull($resolver->resolve(new EndpointContext('http://auth.example.com', 'GET', $path)));
            $config = Configuration::fromArray(['endpoints' => [
                self::STANDARD->value => ['enabled' => true] + $document->fields,
            ]]);
            $this->assertRejected(static fn() => PublicationPlan::fromConfiguration($config, $origin, profile: $profile));
            $this->assertRejected(static fn() => Endpoint::redirect(Route::OpenId, '/metadata', $profile));
        }

        self::assertSame([], Configuration::fromArray(['endpoints' => [self::STANDARD->value => self::FIELDS]])->documents);
        self::assertNull((new EndpointResolver())->resolve(new EndpointContext('https://auth.example.com', 'GET', self::PATH)));
    }

    /** @return iterable<string, array{array<string, mixed>, string|null}> */
    public static function metadata(): iterable
    {
        $base = self::FIELDS;
        foreach (array_keys($base) as $required) {
            yield "missing $required" => [array_diff_key($base, [$required => true]), $required];
        }
        $withoutToken = array_diff_key($base, ['token_endpoint' => true]);
        yield 'implicit only without token endpoint' => [[
            'grant_types_supported' => ['implicit'], 'response_types_supported' => ['id_token', 'id_token token'],
        ] + $withoutToken, null];
        yield 'implicit declaration with code response needs token endpoint' => [
            ['grant_types_supported' => ['implicit']] + $withoutToken, 'token_endpoint',
        ];
        yield 'mixed flows need token endpoint' => [
            ['grant_types_supported' => ['implicit', 'authorization_code']] + $withoutToken, 'token_endpoint',
        ];
        yield 'empty response types' => [['response_types_supported' => []] + $base, 'response_types_supported'];
        yield 'invalid subject type' => [['subject_types_supported' => ['private']] + $base, 'subject_types_supported.0'];
        yield 'missing RS256' => [['id_token_signing_alg_values_supported' => ['ES256']] + $base, 'id_token_signing_alg_values_supported'];
        yield 'valid endpoint authorities and documentation' => [[
            'authorization_endpoint' => 'https://oidc:8443/authorize?profile=dev',
            'token_endpoint' => 'https://127.0.0.1:8443/token',
            'jwks_uri' => 'https://[::1]:8443/keys',
            'userinfo_endpoint' => 'https://localhost:8443/user',
            'registration_endpoint' => 'https://auth.example.com/register',
            'service_documentation' => 'http://localhost:8080/docs',
            'token_endpoint_auth_methods_supported' => ['private_key_jwt'],
        ] + $base, null];
        foreach (['authorization_endpoint', 'token_endpoint', 'jwks_uri', 'userinfo_endpoint', 'registration_endpoint'] as $field) {
            foreach (['http://localhost:8080/service', 'https://user:pass@example.com/service', 'https://example.com:0', 'https://example.com/service#'] as $url) {
                yield "$field rejects $url" => [[$field => $url] + $base, $field];
            }
        }
        yield 'inline private key' => [$base + ['private_key' => ['d' => 'private']], 'private_key'];
        yield 'unsigned client authentication' => [
            $base + ['token_endpoint_auth_signing_alg_values_supported' => ['none']],
            'token_endpoint_auth_signing_alg_values_supported',
        ];
        foreach (['/../tenant', '/tenant%2Fchild', '/.well-known', '?query', '#fragment'] as $suffix) {
            yield "unsafe issuer $suffix" => [['issuer' => $base['issuer'] . $suffix] + $base, 'issuer'];
        }
    }

    public function testEmptyOptionalListsAreOmitted(): void
    {
        $fields = self::FIELDS + ['scopes_supported' => [], 'grant_types_supported' => []];
        $document = self::STANDARD->provide($fields);
        foreach (ValidationProfile::cases() as $profile) {
            $body = self::STANDARD->render($document, profile: $profile)->body;
            self::assertEquals(self::FIELDS, json_decode($body, true, flags: \JSON_THROW_ON_ERROR));
        }
    }

    /** @param array<string, mixed> $fields */
    #[DataProvider('metadata')]
    public function testMetadata(array $fields, ?string $invalidField): void
    {
        $document = self::STANDARD->provide($fields);
        foreach (ValidationProfile::cases() as $profile) {
            $result = self::STANDARD->validate($document, profile: $profile);
            self::assertSame($invalidField, ($result->issues[0] ?? null)?->path);
            if ($invalidField !== null) {
                continue;
            }

            $body = self::STANDARD->render($document, profile: $profile)->body;
            self::assertEquals($fields, json_decode($body, true, flags: \JSON_THROW_ON_ERROR));
        }
    }

    private function assertRejected(callable $publish): void
    {
        try {
            $publish();
            self::fail('Expected publication to fail.');
        } catch (InvalidArgumentException $exception) {
            self::assertNotSame('', $exception->getMessage());
        }
    }
}
