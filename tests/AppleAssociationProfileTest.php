<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\Configuration;
use Alianet\WellKnown\Document\InvalidDocument;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Endpoint;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResolver;
use Alianet\WellKnown\StaticPublishing\PublicationPlan;
use Alianet\WellKnown\Tests\Fixtures\DocumentFixtures;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AppleAssociationProfileTest extends TestCase
{
    private const ID = 'apple-app-site-association';
    private const PATH = '/.well-known/' . self::ID;

    /** @return iterable<string, array{string}> */
    public static function localOrigins(): iterable
    {
        yield 'HTTP on DNS' => ['http://app.test'];
        yield 'localhost' => ['http://localhost:8085'];
        yield 'IPv4' => ['http://127.0.0.1:8080'];
        yield 'IPv6' => ['http://[::1]:8080'];
        yield 'Docker service' => ['http://web:80'];
        yield 'HTTPS with custom port' => ['https://dev.example.com:8443'];
        yield 'HTTPS on localhost' => ['https://localhost'];
    }

    #[DataProvider('localOrigins')]
    public function testLocalOriginRequiresExplicitDevelopmentProfile(string $origin): void
    {
        $config = Configuration::fromArray(['endpoints' => [
            self::ID => ['enabled' => true] + DocumentFixtures::valid()[self::ID],
        ]]);
        $document = $config->documents[self::ID];
        $strictOperations = [
            static fn() => PublicationPlan::fromConfiguration($config, $origin),
            static fn() => Endpoint::discovery($document, $origin),
        ];
        foreach ($strictOperations as $publish) {
            try {
                $publish();
                self::fail('Strict publication accepted a local origin.');
            } catch (InvalidDocument $error) {
                self::assertSame('invalid_origin', $error->issue->code);
            }
        }

        $profile = ValidationProfile::Development;
        self::assertSame(
            'warning',
            Standard::AppleAssociation->publicationOriginIssue($origin, $profile)?->severity->value,
        );
        self::assertSame('error', Standard::AppleAssociation->publicationOriginIssue($origin)?->severity->value);
        self::assertSame(
            'warning',
            Standard::AppleAssociation->publicationOriginIssue($origin, ValidationProfile::Testing)?->severity->value,
        );
        $plan = PublicationPlan::fromConfiguration($config, $origin, profile: $profile);
        $resolver = new EndpointResolver([$origin => [Endpoint::discovery($document, $origin, $profile)]]);
        $result = $resolver->resolve(new EndpointContext($origin, 'GET', self::PATH));
        self::assertSame(200, $result?->statusCode);
        self::assertSame($plan->files[substr(self::PATH, 1)]->body, $result->body);
        self::assertNull($resolver->resolve(new EndpointContext('https://other.test', 'GET', self::PATH)));
    }

    /** @return iterable<string, array{string}> */
    public static function unsafeOrigins(): iterable
    {
        yield 'user information' => ['http://user@localhost'];
        yield 'URL path' => ['http://localhost/other'];
        yield 'query' => ['http://localhost?tenant=other'];
        yield 'fragment' => ['http://localhost#other'];
        yield 'encoded characters' => ['http://localhost%0d'];
        yield 'invalid port' => ['http://localhost:65536'];
        yield 'zero port' => ['http://localhost:0'];
        yield 'host injection' => ["http://localhost\r\nX-Forwarded-Host: example.com"];
        yield 'ambiguous hostname' => ['http://127.1'];
        yield 'invalid IPv6' => ['http://[:::1]'];
    }

    #[DataProvider('unsafeOrigins')]
    public function testDevelopmentRetainsOriginSafetyChecks(string $origin): void
    {
        $document = Standard::AppleAssociation->provide(DocumentFixtures::valid()[self::ID]);
        $this->expectException(InvalidArgumentException::class);
        Endpoint::discovery($document, $origin, ValidationProfile::Development);
    }

    public function testStrictAcceptsProductionOrigin(): void
    {
        self::assertNull(Standard::AppleAssociation->publicationOriginIssue('https://example.com'));
    }

    public function testDevelopmentRetainsIssuerIdentityAndTransportRequirements(): void
    {
        $strictOrigin = 'https://example.com';
        $document = Standard::OAuthServer->provide([
            'issuer' => $strictOrigin,
            'authorization_endpoint' => $strictOrigin . '/authorize',
            'response_types_supported' => ['code'],
        ]);
        self::assertSame(
            Standard::OAuthServer->path(),
            Standard::OAuthServer->publicationPath($document, $strictOrigin, ValidationProfile::Development),
        );
        $this->expectException(InvalidDocument::class);
        Standard::OAuthServer->publicationPath($document, 'http://localhost:8085', ValidationProfile::Development);
    }

    public function testDevelopmentRetainsDocumentValidation(): void
    {
        $document = Standard::AppleAssociation->provide(['webcredentials' => ['apps' => ['invalid']]]);
        $this->expectException(InvalidDocument::class);
        $this->expectExceptionMessage('Invalid list item format.');
        Endpoint::discovery($document, 'http://localhost:8080', ValidationProfile::Development);
    }
}
