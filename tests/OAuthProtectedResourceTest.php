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

final class OAuthProtectedResourceTest extends TestCase
{
    private const Standard STANDARD = Standard::OAuthResource;
    private const string PATH = '/.well-known/oauth-protected-resource';
    private const array FIELDS = ['resource' => 'https://resource.example.com'];

    /** @return iterable<string, array{ValidationProfile, string, string, bool}> */
    public static function origins(): iterable
    {
        $origins = [
            ['https://resource.example.com', 'HTTPS://RESOURCE.EXAMPLE.COM:443/', true],
            ['https://resource.example.com:8443', 'https://resource.example.com:8443', true],
            ['https://app.test', 'https://app.test', true],
            ['https://localhost', 'https://localhost', true],
            ['https://oauth:8443', 'https://oauth:8443', true],
            ['https://127.0.0.1:8443', 'https://127.0.0.1:8443', true],
            ['https://[::1]:8443', 'https://[::1]:8443', true],
            ['http://resource.example.com', 'http://resource.example.com:80', false],
            ['http://localhost:8080', 'http://localhost:8080', false],
            ['http://oauth:8080', 'http://oauth:8080', false],
            ['http://127.0.0.1:8080', 'http://127.0.0.1:8080', false],
            ['http://[::1]:8080', 'http://[::1]:8080', false],
        ];
        foreach (ValidationProfile::cases() as $profile) {
            foreach ($origins as [$origin, $resource, $https]) {
                yield "$profile->value $origin" => [$profile, $origin, $resource, $https];
            }
        }
    }

    #[DataProvider('origins')]
    public function testPublicationModes(
        ValidationProfile $profile,
        string $origin,
        string $resource,
        bool $https,
    ): void {
        $document = self::STANDARD->provide(['resource' => $resource] + self::FIELDS);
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
        $result = $resolver->resolve(new EndpointContext(rtrim($resource, '/'), 'GET', self::PATH));
        self::assertSame(200, $result?->statusCode);
        self::assertSame(['application/json'], $result->headers['Content-Type']);
        self::assertSame(['no-store'], $result->headers['Cache-Control']);
        self::assertSame(['*'], $result->headers['Access-Control-Allow-Origin']);
        $file = $plan->files[substr(self::PATH, 1)];
        self::assertSame('application/json', $file->mediaType);
        self::assertSame($file->body, $result->body);
        $decoded = json_decode($result->body, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);
        self::assertSame($resource, $decoded['resource']);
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
            'https://resource.example.com:8443', 'https://other.example.com', 'http://resource.example.com',
            'https://user@resource.example.com', 'https://resource.example.com:65536', 'https://[::z]',
            'https://resource.example.com/', 'https://resource.example.com?query', 'https://resource.example.com#fragment',
            'https://127.1', 'https://resource.example.com:0', 'https://resource.example.com:0443',
        ];

        foreach (ValidationProfile::cases() as $profile) {
            foreach ($invalid as $origin) {
                $this->assertRejected(static fn() => PublicationPlan::fromConfiguration($config, $origin, profile: $profile));
                $this->assertRejected(static fn() => Endpoint::discovery($document, $origin, $profile));
            }
        }
    }

    #[DataProvider('profiles')]
    public function testExactResourceAndDiscoveryPathRemainIndependent(ValidationProfile $profile): void
    {
        $origin = 'https://resource.example.com:8443';
        $resource = $origin . '/Tenant/';
        $document = self::STANDARD->provide(['resource' => $resource] + self::FIELDS);
        $resolver = new EndpointResolver([$origin => [Endpoint::discovery($document, $origin, $profile)]]);
        $result = $resolver->resolve(new EndpointContext($origin, 'GET', self::PATH . '/Tenant'));
        self::assertNotNull($result);
        $decoded = json_decode($result->body, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);
        $returned = $decoded['resource'];
        self::assertSame($resource, $returned);
        self::assertNotSame(rtrim($resource, '/'), $returned);
        self::assertNull($resolver->resolve(new EndpointContext($origin, 'GET', self::PATH . '/tenant/')));
        self::assertNull($resolver->resolve(new EndpointContext('https://resource.example.com', 'GET', self::PATH . '/Tenant')));
        self::assertNull($resolver->resolve(new EndpointContext($origin, 'GET', self::PATH)));
        self::assertNull($resolver->resolve(new EndpointContext($origin, 'GET', self::PATH . '/Tenant/')));
        $config = Configuration::fromArray(['endpoints' => [
            self::STANDARD->value => ['enabled' => true] + $document->fields,
        ]]);
        $this->assertRejected(static fn() => PublicationPlan::fromConfiguration($config, $origin, profile: $profile));
        self::assertSame([], Configuration::fromArray(['endpoints' => [self::STANDARD->value => self::FIELDS]])->documents);
    }

    /** @return iterable<array{ValidationProfile}> */
    public static function profiles(): iterable
    {
        foreach (ValidationProfile::cases() as $profile) {
            yield $profile->value => [$profile];
        }
    }

    /** @return iterable<string, array{array<string, mixed>, string|null}> */
    public static function metadata(): iterable
    {
        yield 'minimal' => [self::FIELDS, null];
        yield 'unsigned claims' => [self::FIELDS + [
            'resource_name' => 'Bibliothèque',
            'resource_documentation' => 'http://localhost:8080/docs',
            'resource_policy_uri' => 'https://resource.example.com/policy',
            'resource_tos_uri' => 'https://resource.example.com/terms',
            'jwks_uri' => 'https://[::1]:8443/keys',
            'authorization_servers' => ['https://AUTH.example.com:443/Tenant/'],
            'scopes_supported' => ['books:read'],
            'bearer_methods_supported' => ['header', 'body', 'query'],
            'resource_signing_alg_values_supported' => ['ES256'],
            'authorization_details_types_supported' => ['books'],
            'dpop_signing_alg_values_supported' => ['ES256'],
            'dpop_bound_access_tokens_required' => true,
            'tls_client_certificate_bound_access_tokens' => false,
        ], null];
        yield 'missing resource' => [[], 'resource'];
        foreach ([
            'resource' => 'https://resource.example.com?key=value',
            'jwks_uri' => 'http://localhost/keys',
            'resource_documentation' => 'https://user:pass@resource.example.com/docs',
            'resource_policy_uri' => 'https://[::bad::]/policy',
            'resource_tos_uri' => '/terms',
            'dpop_bound_access_tokens_required' => 'false',
            'tls_client_certificate_bound_access_tokens' => 1,
            'resource_signing_alg_values_supported' => ['none'],
            'dpop_signing_alg_values_supported' => ['none'],
            'authorization_details_types_supported' => ['first' => 'books'],
            'signed_metadata' => 'a.b.c',
            'private_key' => ['d' => 'private'],
        ] as $key => $value) {
            yield $key => [[$key => $value] + self::FIELDS, $key];
        }
        yield 'symmetric DPoP' => [
            self::FIELDS + ['dpop_signing_alg_values_supported' => ['HS256']], 'dpop_signing_alg_values_supported',
        ];
        yield 'invalid scopes' => [self::FIELDS + ['scopes_supported' => ['books read']], 'scopes_supported.0'];
        yield 'invalid method' => [self::FIELDS + ['bearer_methods_supported' => ['cookie']], 'bearer_methods_supported.0'];
        yield 'HTTP authorization server' => [
            self::FIELDS + ['authorization_servers' => ['http://localhost']], 'authorization_servers.0.issuer',
        ];
        foreach (['/../tenant', '/tenant%2Fchild', '/.well-known', '#fragment'] as $suffix) {
            yield $suffix => [['resource' => self::FIELDS['resource'] . $suffix], 'resource'];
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

    public function testEmptyBearerMethodsRetainTheirExplicitMeaning(): void
    {
        $expected = self::FIELDS + ['bearer_methods_supported' => []];
        $document = self::STANDARD->provide($expected + ['authorization_servers' => [], 'scopes_supported' => []]);
        foreach (ValidationProfile::cases() as $profile) {
            $body = self::STANDARD->render($document, profile: $profile)->body;
            self::assertSame($expected, json_decode($body, true, flags: \JSON_THROW_ON_ERROR));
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
