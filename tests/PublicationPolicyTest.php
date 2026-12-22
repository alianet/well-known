<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\Configuration;
use Alianet\WellKnown\Document\InvalidDocument;
use Alianet\WellKnown\Document\PublicationPolicy;
use Alianet\WellKnown\Document\Severity;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Endpoint;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResolver;
use Alianet\WellKnown\Http\Origin;
use Alianet\WellKnown\Http\Route;
use Alianet\WellKnown\StaticPublishing\PublicationPlan;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PublicationPolicyTest extends TestCase
{
    /** @return iterable<string, array{Standard|Route, ValidationProfile, string, ?Severity}> */
    public static function matrix(): iterable
    {
        $atDefaultPort = [
            Standard::AppleAssociation, Standard::AppleMerchant, Standard::AppleMerchantTxt, Standard::Atproto,
            Standard::MatrixClient, Standard::MatrixServer, Standard::Microsoft, Standard::Nostr, Standard::WebAuthn,
        ];
        $atCustomPort = [Standard::AssetLinks, Standard::DidWeb, Standard::Terraform];
        $anyOrigin = [Standard::TdmRep, Standard::Trust, Standard::ReputeTemplate, Standard::Csvm, Standard::IcDomains, Standard::OpenResourceDiscovery];
        $special = [Standard::HttpOpportunistic, ...$anyOrigin, Standard::MtaSts, ...$atDefaultPort, ...$atCustomPort];
        $https = array_values(array_filter(
            [...Standard::cases(), Route::CalDav, Route::CardDav, Route::ChangePassword, Route::WebFinger],
            static fn(Standard|Route $endpoint): bool => !\in_array($endpoint, $special, true),
        ));
        $origins = [
            'https://service.example.com' => [...$https, ...$atDefaultPort, ...$atCustomPort],
            'https://service.example.com:443' => [...$https, ...$atDefaultPort, ...$atCustomPort],
            'https://service.example.com:8443' => [...$https, ...$atCustomPort],
            'https://mta-sts.example.com' => [...$https, ...$atDefaultPort, ...$atCustomPort, Standard::MtaSts],
            'https://mta-sts.example.com:443' => [...$https, ...$atDefaultPort, ...$atCustomPort, Standard::MtaSts],
            'https://localhost' => [...$https, Standard::MatrixClient, Standard::MatrixServer],
            'https://web:8443' => $https,
            'https://127.0.0.1' => [...$https, Standard::MatrixClient],
            'https://127.0.0.1:8443' => $https,
            'https://[::1]' => [...$https, Standard::MatrixClient],
            'https://[::1]:8443' => $https,
            'http://example.com' => [Standard::HttpOpportunistic],
            'http://example.com:80' => [Standard::HttpOpportunistic],
            'http://localhost:8080' => [Standard::HttpOpportunistic, Standard::TrafficAdvice],
            'http://web:8080' => [Standard::HttpOpportunistic],
            'http://127.0.0.1:8080' => [Standard::HttpOpportunistic, Standard::TrafficAdvice],
            'http://[::1]:8080' => [Standard::HttpOpportunistic, Standard::TrafficAdvice],
        ];
        $endpoints = [...Standard::cases(), ...Route::cases()];
        foreach ($endpoints as $endpoint) {
            $standard = Standard::tryFrom($endpoint->value) ?? $endpoint;
            foreach (ValidationProfile::cases() as $profile) {
                foreach ($origins as $origin => $allowed) {
                    $strict = $profile === ValidationProfile::Strict
                        || ($standard === Standard::DidWeb && !Origin::fromString($origin)->isDnsHost());
                    $expected = \in_array($standard, $allowed, true) || \in_array($standard, $anyOrigin, true)
                        ? null
                        : ($strict ? Severity::Error : Severity::Warning);
                    yield $endpoint::class . " $endpoint->value $profile->value $origin" => [
                        $endpoint, $profile, $origin, $expected,
                    ];
                }
            }
        }
    }

    #[DataProvider('matrix')]
    public function testPublicationPolicyMatrix(
        Standard|Route $endpoint,
        ValidationProfile $profile,
        string $origin,
        ?Severity $expected,
    ): void {
        $issue = PublicationPolicy::issue($endpoint, Origin::fromString($origin), $profile);
        self::assertSame($expected, $issue?->severity);
    }

    public function testPreviewDiscoveryPreservesIdentifiersAndStaticParity(): void
    {
        $origin = 'http://[2001:db8::1]:8080';
        $identifier = 'HTTP://[2001:0DB8:0:0:0:0:0:1]:8080';
        $anchor = $identifier . Standard::ApiCatalog->path();
        $issuer = [
            'issuer' => $identifier,
            'authorization_endpoint' => 'https://example.com/authorize',
            'token_endpoint' => 'https://example.com/token',
            'response_types_supported' => ['code'],
        ];
        $settings = [
            Standard::OAuthServer->value => $issuer,
            Standard::OAuthResource->value => ['resource' => $identifier],
            Standard::OpenId->value => $issuer + [
                'jwks_uri' => 'https://example.com/keys',
                'subject_types_supported' => ['public'],
                'id_token_signing_alg_values_supported' => ['RS256'],
            ],
            Standard::ApiCatalog->value => [
                'anchor' => $anchor,
                'urls' => ['https://example.com/api'],
            ],
        ];

        foreach ($settings as $id => $fields) {
            $config = Configuration::fromArray(['endpoints' => [$id => ['enabled' => true] + $fields]]);
            $standard = Standard::from($id);
            foreach ([ValidationProfile::Development, ValidationProfile::Testing] as $profile) {
                $plan = PublicationPlan::fromConfiguration($config, $origin, profile: $profile);
                $endpoint = Endpoint::discovery($config->documents[$id], $origin, $profile);
                $resolver = new EndpointResolver([$origin => [$endpoint]]);
                $result = $resolver->resolve(new EndpointContext($identifier, 'GET', $standard->path()));
                self::assertSame(200, $result?->statusCode);
                $key = substr($standard->path(), 1);
                self::assertSame($plan->files[$key]->body, $result->body);
                self::assertEquals($plan->responsePolicies[$key], $endpoint->policy);
                self::assertStringContainsString($identifier, $result->body);
                if ($standard === Standard::ApiCatalog) {
                    $link = '<' . $anchor . '>; rel="api-catalog"';
                    self::assertSame([$link], $result->headers['Link']);
                    self::assertSame($link, $plan->responsePolicies[$key]->successHeaders()['Link']);
                }
                self::assertNull($resolver->resolve(
                    new EndpointContext('http://[2001:db8::1]:8081', 'GET', $standard->path()),
                ));
            }
        }
    }

    public function testPreviewRejectsUnsafeIdentifiers(): void
    {
        $standard = Standard::OAuthResource;
        $invalid = [
            'http://user@web:8080',
            'http://web:8080/api?query',
            'http://web:8080/api#fragment',
            'http://web:8080/api/../other',
            'http://web:8080/api/%2fother',
        ];
        foreach ($invalid as $resource) {
            $document = $standard->provide(['resource' => $resource]);
            self::assertFalse($standard->validate($document, profile: ValidationProfile::Development)->isValid());
        }
    }

    public function testEquivalentDefaultPortBindsWithoutChangingResourceIdentifier(): void
    {
        $resource = 'https://example.com:443';
        $document = Standard::OAuthResource->provide(['resource' => $resource]);
        $endpoint = Endpoint::discovery($document, 'https://example.com');
        $resolver = new EndpointResolver([$resource => [$endpoint]]);
        $request = new EndpointContext('https://example.com', 'GET', Standard::OAuthResource->path());
        $result = $resolver->resolve($request);

        self::assertSame('{"resource":"' . $resource . '"}' . "\n", $result?->body);
    }

    public function testSecurityCanonicalTextStillMatchesTheConfiguredPublicationUriExactly(): void
    {
        $uri = 'http://localhost:80' . Standard::Security->path();
        $document = Standard::Security->provide([
            'canonical' => [$uri],
            'contact' => ['mailto:security@example.com'],
            'expires' => '2030-06-01T00:00:00Z',
        ]);
        $profile = ValidationProfile::Testing;
        $rendered = Standard::Security->render($document, new DateTimeImmutable('2030-01-01'), $profile);
        self::assertStringContainsString("Canonical: $uri\n", $rendered->body);
        self::assertSame(Standard::Security->path(), Standard::Security->publicationPath(
            $document,
            'http://localhost:80',
            $profile,
        ));

        $this->expectException(InvalidDocument::class);
        Standard::Security->publicationPath($document, 'http://localhost', $profile);
    }
}
