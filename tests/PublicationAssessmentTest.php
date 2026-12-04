<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Capability\PublicationMode;
use Alianet\WellKnown\Document\Configuration;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Endpoint;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResolver;
use Alianet\WellKnown\Http\Route;
use Alianet\WellKnown\Publication\AssessmentStatus;
use Alianet\WellKnown\Publication\PublicationAssessor;
use Alianet\WellKnown\Publication\UnsupportedPublication;
use Alianet\WellKnown\StaticPublishing\PublicationPlan;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PublicationAssessmentTest extends TestCase
{
    /** @return iterable<array{Standard, string, array<string, mixed>, string}> */
    public static function discovery(): iterable
    {
        $oauth = [
            'authorization_endpoint' => 'https://auth.example.com/authorize',
            'token_endpoint' => 'https://auth.example.com/token',
            'response_types_supported' => ['code'],
        ];

        yield [Standard::OAuthServer, 'issuer', $oauth, '/.well-known/oauth-authorization-server/Tenant'];
        yield [Standard::OAuthResource, 'resource', [], '/.well-known/oauth-protected-resource/Tenant'];
        yield [Standard::OpenId, 'issuer', $oauth + [
            'jwks_uri' => 'https://auth.example.com/keys',
            'subject_types_supported' => ['public'],
            'id_token_signing_alg_values_supported' => ['RS256'],
        ], '/Tenant/.well-known/openid-configuration'];
    }

    /** @param array<string, mixed> $fields */
    #[DataProvider('discovery')]
    public function testPathScopeMatchesRealPublishers(Standard $standard, string $key, array $fields, string $path): void
    {
        $origin = 'https://auth.example.com';
        $fields[$key] = 'HTTPS://AUTH.EXAMPLE.COM:443/Tenant/';
        $document = $standard->provide($fields);
        $fieldOnly = PublicationAssessor::document($document);
        self::assertSame(AssessmentStatus::Accepted, $fieldOnly->document);
        self::assertSame(AssessmentStatus::NotEvaluated, $fieldOnly->publication);
        $static = PublicationAssessor::document($document, $origin);
        self::assertSame(AssessmentStatus::Accepted, $static->origin);
        self::assertSame(AssessmentStatus::Unsupported, $static->publication);
        self::assertSame('unsupported_static_path', $static->issues[0]->code);
        self::assertSame($key, $static->issues[0]->path);
        $dynamic = PublicationAssessor::document($document, $origin, PublicationMode::Dynamic);
        self::assertSame(AssessmentStatus::Accepted, $dynamic->publication);
        self::assertSame($path, $dynamic->path);
        $resolver = new EndpointResolver([$origin => [Endpoint::discovery($document, $origin)]]);
        $result = $resolver->resolve(new EndpointContext($origin, 'GET', $path));
        self::assertNotNull($result);
        self::assertStringContainsString('HTTPS://AUTH.EXAMPLE.COM:443/Tenant/', $result->body);

        try {
            PublicationPlan::fromConfiguration(self::configuration($standard, $fields), $origin);
            self::fail('Expected static planning to reject path-scoped discovery.');
        } catch (UnsupportedPublication $error) {
            self::assertEquals($static->issues[0], $error->issue);
        }

        $fields[$key] = $origin;
        $root = $standard->provide($fields);
        foreach ([PublicationMode::Static, PublicationMode::Dynamic] as $mode) {
            $assessment = PublicationAssessor::document($root, $origin, $mode);
            self::assertSame(AssessmentStatus::Accepted, $assessment->publication);
            self::assertSame($standard->path(), $assessment->path);
        }

        self::assertArrayHasKey(
            substr($standard->path(), 1),
            PublicationPlan::fromConfiguration(self::configuration($standard, $fields), $origin)->files,
        );
    }

    public function testPreviewAndRouteDiagnostics(): void
    {
        $did = Standard::Atproto->provide(['did' => 'did:web:localhost']);
        $origin = 'https://handle.example.com';
        $strict = PublicationAssessor::document($did, $origin);
        self::assertSame(AssessmentStatus::Accepted, $strict->document);
        self::assertSame(AssessmentStatus::Invalid, $strict->publication);
        self::assertSame('invalid_did', $strict->issues[0]->code);
        foreach ([ValidationProfile::Development, ValidationProfile::Testing] as $profile) {
            $assessment = PublicationAssessor::document($did, $origin, profile: $profile);
            self::assertSame(AssessmentStatus::Accepted, $assessment->publication);
            self::assertSame(AssessmentStatus::Invalid, $assessment->strictLocalChecks);
            self::assertSame(AssessmentStatus::NotEvaluated, $assessment->deploymentReadiness);
            self::assertTrue($assessment->hasWarnings());
            self::assertSame('invalid_did', $assessment->issues[0]->code);
            $local = PublicationAssessor::document($did, 'http://localhost:9000', profile: $profile);
            self::assertSame(['invalid_origin', 'invalid_did'], array_column($local->issues, 'code'));
            $invalid = PublicationAssessor::document(
                Standard::Atproto->provide(['did' => 'did:web:localhost:bad']),
                $origin,
                profile: $profile,
            );
            self::assertSame(AssessmentStatus::Invalid, $invalid->document);
            self::assertSame(AssessmentStatus::Invalid, $invalid->publication);

            $webFinger = PublicationAssessor::route(Route::WebFinger, 'http://localhost', profile: $profile);
            self::assertSame(AssessmentStatus::NotEvaluated, $webFinger->document);
            self::assertSame(AssessmentStatus::Accepted, $webFinger->publication);
            self::assertTrue($webFinger->hasWarnings());

            $redirect = PublicationAssessor::route(Route::CalDav, 'http://localhost', '//example.invalid', $profile);
            self::assertSame(AssessmentStatus::Invalid, $redirect->publication);
            self::assertSame('invalid_redirect_target', $redirect->issues[0]->code);
        }

        $webFinger = PublicationAssessor::route(Route::WebFinger, 'http://localhost');
        self::assertSame(AssessmentStatus::Invalid, $webFinger->origin);
        self::assertSame(AssessmentStatus::Invalid, $webFinger->publication);
    }

    public function testFixedClockAndExactCanonicalBinding(): void
    {
        $document = Standard::Security->provide([
            'contact' => ['mailto:security@example.com'],
            'expires' => '2027-01-02T00:00:00Z',
            'canonical' => ['https://[2001:0DB8:0:0:0:0:0:1]:443/.well-known/security.txt'],
        ]);
        $now = new DateTimeImmutable('2027-01-01T00:00:00Z');
        $accepted = PublicationAssessor::document($document, 'https://[2001:0DB8:0:0:0:0:0:1]:443', now: $now);
        self::assertSame(AssessmentStatus::Accepted, $accepted->publication);
        $origin = 'https://[2001:0DB8:0:0:0:0:0:1]:443';
        $plan = PublicationPlan::fromConfiguration(self::configuration(Standard::Security, $document->fields), $origin, $now);
        $resolver = new EndpointResolver([$origin => [Endpoint::discovery($document, $origin, now: $now)]]);
        $response = $resolver->resolve(
            new EndpointContext('https://[2001:db8::1]', 'GET', '/.well-known/security.txt'),
            $now,
        );
        self::assertNotNull($response);
        self::assertSame($plan->files['.well-known/security.txt']->body, $response->body);
        $mismatch = PublicationAssessor::document($document, 'https://[2001:db8::1]', now: $now);
        self::assertSame(AssessmentStatus::Accepted, $mismatch->origin);
        self::assertSame(AssessmentStatus::Invalid, $mismatch->publication);
        self::assertSame('origin_mismatch', $mismatch->issues[0]->code);
        $expired = PublicationAssessor::document($document, now: $now->modify('+1 day'));
        self::assertSame(AssessmentStatus::Invalid, $expired->document);
        self::assertSame('expired', $expired->issues[0]->code);
    }

    /** @param array<array-key, mixed> $fields */
    private static function configuration(Standard $standard, array $fields): Configuration
    {
        return Configuration::fromArray(['endpoints' => [$standard->value => ['enabled' => true] + $fields]]);
    }
}
