<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\InvalidDocument;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Endpoint;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResolver;
use Alianet\WellKnown\Wire\IdentityMatch;
use Alianet\WellKnown\Wire\JsonDocumentParser;
use Alianet\WellKnown\Wire\ParseContext;
use Alianet\WellKnown\Wire\ParseOutcome;
use PHPUnit\Framework\TestCase;

final class NfvOAuthServerTest extends TestCase
{
    private const string ORIGIN = 'https://auth.example.com';
    private const array SERVER = [
        'issuer' => 'https://auth.example.com/Tenant/',
        'token_endpoint' => 'https://example.com/token',
        'jwks_uri' => 'https://example.com/keys',
        'response_types_supported' => ['token nfv_token'],
        'grant_types_supported' => ['client_credentials'],
        'nfv_token_signing_alg_values_supported' => ['RS256'],
        'tls_client_certificate_bound_access_tokens' => true,
    ];

    public function testIssuerSuffixAndRoundTrip(): void
    {
        $standard = Standard::NfvOAuthServer;
        $fields = self::SERVER;
        $document = $standard->provide($fields);
        foreach (ValidationProfile::cases() as $profile) {
            $endpoint = Endpoint::discovery($document, self::ORIGIN, $profile);
            $resolver = new EndpointResolver([self::ORIGIN => [$endpoint]]);
            $path = '/.well-known/nfv-oauth-server-configuration/Tenant';
            $get = $resolver->resolve(new EndpointContext(self::ORIGIN, 'GET', $path));
            self::assertNotNull($get);
            self::assertJsonStringEqualsJsonString(json_encode($fields, \JSON_THROW_ON_ERROR), $get->body);
            $wire = (new JsonDocumentParser($standard, $profile))->parse($get->body, new ParseContext());
            self::assertSame(ParseOutcome::Parsed, $wire->outcome);
            self::assertSame(IdentityMatch::Matched, IdentityMatch::compare($standard, $wire->value(), self::SERVER['issuer']));
            self::assertSame(IdentityMatch::Mismatched, IdentityMatch::compare($standard, $wire->value(), self::ORIGIN . '/Tenant'));
            self::assertNull($resolver->resolve(new EndpointContext(self::ORIGIN, 'GET', '/Tenant' . $standard->path())));
            self::assertNull($resolver->resolve(new EndpointContext('https://other.example', 'GET', $path)));
        }

        $this->expectException(InvalidDocument::class);
        $standard->publicationPath($document, 'https://other.example');
    }

    public function testRequiredFieldsAndCapabilities(): void
    {
        $standard = Standard::NfvOAuthServer;
        $parser = new JsonDocumentParser($standard, ValidationProfile::Strict);
        foreach (array_keys(self::SERVER) as $key) {
            $fields = self::SERVER;
            unset($fields[$key]);
            self::assertFalse($standard->validate($standard->provide($fields))->isValid());
            self::assertSame(ParseOutcome::Invalid, $parser->parse(json_encode($fields, \JSON_THROW_ON_ERROR), new ParseContext())->outcome);
        }
        foreach ([
            ['response_types_supported' => ['token', 'nfv_token']],
            ['grant_types_supported' => ['authorization_code']],
            ['nfv_token_signing_alg_values_supported' => ['ES256']],
            ['nfv_token_signing_alg_values_supported' => ['RS256', 'none']],
            ['tls_client_certificate_bound_access_tokens' => false],
            ['token_endpoint_auth_methods_supported' => ['none']],
            ['token_endpoint_auth_signing_alg_values_supported' => ['none']],
            ['issuer' => self::ORIGIN . '?query'],
            ['jwks_uri' => 'https://user:pass@example.com/keys'],
            ['claims_supported' => ["bad\nclaim"]],
            ['claims_supported' => ['-----BEGIN PRIVATE KEY-----']],
            ['claims_supported' => [str_repeat('x', 262144)]],
        ] as $override) {
            foreach (ValidationProfile::cases() as $profile) {
                $result = $standard->validate($standard->provide($override + self::SERVER), profile: $profile);
                self::assertFalse($result->isValid());
                self::assertStringNotContainsString('PRIVATE KEY', $result->issues[0]->message);
            }
        }
    }

    public function testSizeBoundaryAndOptionalFields(): void
    {
        $standard = Standard::NfvOAuthServer;
        $fields = self::SERVER + [
            'require_request_uri_registration' => false,
            'token_endpoint_auth_methods_supported' => ['tls_client_auth'],
            'claims_supported' => ['x'],
        ];
        $size = \strlen($standard->render($standard->provide($fields))->body);
        $fields['claims_supported'] = [str_repeat('x', 262145 - $size)];
        self::assertSame(262144, \strlen($standard->render($standard->provide($fields))->body));
        $fields['claims_supported'][0] .= 'x';
        self::assertFalse($standard->validate($standard->provide($fields))->isValid());
    }

    public function testPreviewAndOAuthIsolation(): void
    {
        $standard = Standard::NfvOAuthServer;
        $fields = ['issuer' => 'http://localhost:8080', 'claims_supported' => []] + self::SERVER;
        $doc = $standard->provide($fields);
        self::assertFalse($standard->validate($doc)->isValid());
        foreach ([ValidationProfile::Development, ValidationProfile::Testing] as $profile) {
            self::assertStringNotContainsString('claims_supported', $standard->render($doc, profile: $profile)->body);
        }
        $oauth = Standard::OAuthServer;
        self::assertFalse($oauth->validate($oauth->provide(self::SERVER))->isValid());
    }
}
