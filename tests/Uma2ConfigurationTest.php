<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\InvalidDocument;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Endpoint;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResolver;
use Alianet\WellKnown\Wire\JsonDocumentParser;
use Alianet\WellKnown\Wire\ParseContext;
use Alianet\WellKnown\Wire\ParseOutcome;
use PHPUnit\Framework\TestCase;

final class Uma2ConfigurationTest extends TestCase
{
    private const string ORIGIN = 'https://auth.example.com';
    private const array SERVER = [
        'issuer' => self::ORIGIN . '/Tenant/',
        'authorization_endpoint' => self::ORIGIN . '/authorize',
        'token_endpoint' => self::ORIGIN . '/token',
        'response_types_supported' => ['code'],
    ];

    public function testIssuerSuffixAndRoundTrip(): void
    {
        $standard = Standard::Uma2Configuration;
        $fields = self::SERVER + [
            'claims_interaction_endpoint' => self::ORIGIN . '/claims',
            'uma_profiles_supported' => ['urn:example:profile', 'https://example.com/profile'],
            'grant_types_supported' => ['authorization_code', 'urn:ietf:params:oauth:grant-type:uma-ticket'],
        ];
        $document = $standard->provide($fields);
        foreach (ValidationProfile::cases() as $profile) {
            $endpoint = Endpoint::discovery($document, self::ORIGIN, $profile);
            $resolver = new EndpointResolver([self::ORIGIN => [$endpoint]]);
            $path = '/Tenant/.well-known/uma2-configuration';
            $get = $resolver->resolve(new EndpointContext(self::ORIGIN, 'GET', $path));
            self::assertNotNull($get);
            self::assertJsonStringEqualsJsonString(json_encode($fields, \JSON_THROW_ON_ERROR), $get->body);
            $wire = (new JsonDocumentParser($standard, $profile))->parse($get->body, new ParseContext());
            self::assertSame(ParseOutcome::Parsed, $wire->outcome);
            self::assertNull($resolver->resolve(new EndpointContext(self::ORIGIN, 'GET', $standard->path() . '/Tenant')));
            self::assertNull($resolver->resolve(new EndpointContext('https://other.example', 'GET', $path)));
        }

        $this->expectException(InvalidDocument::class);
        $standard->publicationPath($document, 'https://other.example');
    }

    public function testOptionalListsAreOmittedWithoutChangingOAuth(): void
    {
        $standard = Standard::Uma2Configuration;
        $fields = self::SERVER + ['grant_types_supported' => [], 'scopes_supported' => [], 'uma_profiles_supported' => []];
        $body = $standard->render($standard->provide($fields))->body;
        self::assertSame(self::SERVER, json_decode($body, true, flags: \JSON_THROW_ON_ERROR));
        $oauth = Standard::OAuthServer;
        foreach (['claims_interaction_endpoint' => self::ORIGIN . '/claims', 'uma_profiles_supported' => ['urn:example:test']] as $name => $value) {
            self::assertFalse($oauth->validate($oauth->provide(self::SERVER + [$name => $value]))->isValid());
        }
    }

    public function testRejectedMetadata(): void
    {
        $standard = Standard::Uma2Configuration;
        $missing = self::SERVER;
        unset($missing['response_types_supported']);
        foreach ([
            $missing,
            self::SERVER + ['claims_redirect_uris' => [self::ORIGIN . '/return']],
            self::SERVER + ['claim_token_formats_supported' => ['jwt']],
            self::SERVER + ['claims_interaction_endpoint' => self::ORIGIN . '/claims#x'],
            self::SERVER + ['uma_profiles_supported' => ['urn:example:valid', 'not a uri']],
            self::SERVER + ['uma_profiles_supported' => 'urn:example:valid'],
            self::SERVER + ['token_endpoint_auth_signing_alg_values_supported' => ['none']],
            self::SERVER + ['scopes_supported' => ['valid', 'invalid scope']],
        ] as $fields) {
            foreach (ValidationProfile::cases() as $profile) {
                self::assertFalse($standard->validate($standard->provide($fields), profile: $profile)->isValid());
            }
        }
    }
}
