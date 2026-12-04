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
use Alianet\WellKnown\StaticPublishing\PublicationPlan;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OAuthAuthorizationServerTest extends TestCase
{
    private const Standard STANDARD = Standard::OAuthServer;
    private const string PATH = '/.well-known/oauth-authorization-server';
    private const array FIELDS = [
        'issuer' => 'https://auth.example.com',
        'authorization_endpoint' => 'https://auth.example.com/authorize',
        'token_endpoint' => 'https://auth.example.com/token',
        'response_types_supported' => ['code'],
    ];

    /** @return iterable<string, array{ValidationProfile, string, string, bool}> */
    public static function origins(): iterable
    {
        $origins = [
            ['https://auth.example.com', 'HTTPS://AUTH.EXAMPLE.COM:443/', true],
            ['https://auth.example.com:8443', 'https://auth.example.com:8443', true],
            ['https://localhost', 'https://localhost', true],
            ['https://oauth:8443', 'https://oauth:8443', true],
            ['https://127.0.0.1:8443', 'https://127.0.0.1:8443', true],
            ['https://[::1]:8443', 'https://[::1]:8443', true],
            ['http://auth.example.com', 'http://auth.example.com:80', false],
            ['http://localhost:8080', 'http://localhost:8080', false],
            ['http://oauth:8080', 'http://oauth:8080', false],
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
        $config = Configuration::fromArray(['endpoints' => [
            self::STANDARD->value => ['enabled' => true] + $document->fields,
        ]]);
        $severity = $https ? null : ($profile === ValidationProfile::Strict ? Severity::Error : Severity::Warning);
        self::assertSame($severity, self::STANDARD->publicationOriginIssue($origin, $profile)?->severity);
        self::assertSame($severity, (self::STANDARD->validate($document, profile: $profile)->issues[0] ?? null)?->severity);

        if ($severity === Severity::Error) {
            $this->assertRejected(static fn() => PublicationPlan::fromConfiguration($config, $origin, profile: $profile));
            $this->assertRejected(static fn() => Endpoint::discovery($document, $origin, $profile));

            return;
        }

        $plan = PublicationPlan::fromConfiguration($config, $origin, profile: $profile);
        $endpoint = Endpoint::discovery($document, $origin, $profile);
        $resolver = new EndpointResolver([$origin => [$endpoint]]);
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
            'https://127.1',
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
        $origin = 'https://auth.example.com:8443';
        $issuer = $origin . '/Tenant/';
        $document = self::STANDARD->provide(['issuer' => $issuer] + self::FIELDS);
        $resolver = new EndpointResolver([$origin => [Endpoint::discovery($document, $origin)]]);
        $result = $resolver->resolve(new EndpointContext($origin, 'GET', self::PATH . '/Tenant'));
        self::assertNotNull($result);
        $decoded = json_decode($result->body, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);
        $returned = $decoded['issuer'];
        self::assertSame($issuer, $returned);
        self::assertNotSame(rtrim($issuer, '/'), $returned);
        self::assertNull($resolver->resolve(new EndpointContext($origin, 'GET', self::PATH . '/tenant')));
        self::assertNull($resolver->resolve(new EndpointContext('https://auth.example.com', 'GET', self::PATH . '/Tenant')));
        self::assertNull($resolver->resolve(new EndpointContext($origin, 'GET', self::PATH)));
        self::assertSame([], Configuration::fromArray(['endpoints' => [self::STANDARD->value => self::FIELDS]])->documents);
    }

    /** @return iterable<string, array{array<string, mixed>, string|null}> */
    public static function metadata(): iterable
    {
        $base = self::FIELDS;
        yield 'default grants need authorization' => [array_diff_key($base, ['authorization_endpoint' => true]), 'authorization_endpoint'];
        yield 'grants with no authorization endpoint' => [[
            'grant_types_supported' => ['client_credentials', 'urn:ietf:params:oauth:grant-type:token-exchange'],
            ...array_diff_key($base, ['authorization_endpoint' => true]),
        ], null];
        yield 'implicit only without token endpoint' => [[
            'grant_types_supported' => ['implicit'], 'response_types_supported' => ['token'],
        ] + array_diff_key($base, ['token_endpoint' => true]), null];
        yield 'mixed grants need token endpoint' => [[
            'grant_types_supported' => ['implicit', 'client_credentials'],
        ] + array_diff_key($base, ['token_endpoint' => true]), 'token_endpoint'];
        yield 'required response types' => [array_diff_key($base, ['response_types_supported' => true]), 'response_types_supported'];
        yield 'empty response types' => [['response_types_supported' => []] + $base, 'response_types_supported'];
        yield 'optional unsigned claims' => [$base + [
            'response_modes_supported' => ['query'],
            'ui_locales_supported' => ['en-US'],
            'service_documentation' => 'http://localhost:8080/docs',
            'op_policy_uri' => 'https://auth.example.com/policy',
            'op_tos_uri' => 'https://auth.example.com/terms',
            'jwks_uri' => 'https://[::1]:8443/keys',
            'revocation_endpoint' => 'https://127.0.0.1:8443/revoke',
            'introspection_endpoint' => 'https://oauth:8443/introspect',
        ], null];
        yield 'JWKS over HTTP' => [$base + ['jwks_uri' => 'http://localhost:8080/keys'], 'jwks_uri'];
        yield 'URL credentials' => [$base + ['revocation_endpoint' => 'https://user:pass@auth.example.com/revoke'], 'revocation_endpoint'];
        yield 'inline private key' => [$base + ['private_key' => ['d' => 'private']], 'private_key'];
        yield 'signed metadata' => [$base + ['signed_metadata' => 'a.b.c'], 'signed_metadata'];
        foreach (['/../tenant', '/tenant%2Fchild', '/.well-known', '?query', '#fragment'] as $suffix) {
            yield "unsafe issuer $suffix" => [['issuer' => $base['issuer'] . $suffix] + $base, 'issuer'];
        }
        foreach (['token', 'revocation', 'introspection'] as $endpoint) {
            $methods = $endpoint . '_endpoint_auth_methods_supported';
            $algorithms = $endpoint . '_endpoint_auth_signing_alg_values_supported';
            $jwt = $base + [$methods => ['private_key_jwt', 'client_secret_jwt']];
            yield "$endpoint JWT" => [$jwt + [$algorithms => ['RS256']], null];
            yield "$endpoint missing JWT algorithms" => [$jwt, $algorithms];
            yield "$endpoint unsigned JWT" => [$jwt + [$algorithms => ['none']], $algorithms];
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
