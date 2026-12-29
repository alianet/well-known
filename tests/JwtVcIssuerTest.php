<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\InvalidDocument;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Publication\UnsupportedPublication;
use Alianet\WellKnown\StaticPublishing\PublicationPlan;
use Alianet\WellKnown\Wire\IdentityMatch;
use Alianet\WellKnown\Wire\JsonDocumentParser;
use Alianet\WellKnown\Wire\ParseContext;
use Alianet\WellKnown\Wire\ParseOutcome;
use PHPUnit\Framework\TestCase;

final class JwtVcIssuerTest extends TestCase
{
    private const string ORIGIN = 'https://issuer.example:8443';
    private const array KEY = ['kty' => 'OKP', 'crv' => 'Ed25519', 'x' => '11qYAYKxCrfVS_7TyWQHOg7hcvPapiMlrwIaaPcHURo'];
    private const array URI = ['jwks_uri' => 'https://keys.example/set'];

    public function testTenantPathPreservesIssuer(): void
    {
        $standard = Standard::JwtVcIssuer;
        $issuer = self::ORIGIN . '/Tenant/42/';
        $fields = ['issuer' => $issuer, 'jwks' => ['keys' => [self::KEY]]];
        $document = $standard->provide($fields);
        self::assertSame('/.well-known/jwt-vc-issuer/Tenant/42', $standard->publicationPath($document, self::ORIGIN));
        $body = $standard->render($document)->body;
        self::assertSame($fields, json_decode($body, true, flags: \JSON_THROW_ON_ERROR));
        $result = (new JsonDocumentParser($standard))->parse($body, new ParseContext());
        self::assertSame(ParseOutcome::Parsed, $result->outcome);
        self::assertSame(IdentityMatch::Matched, IdentityMatch::compare($standard, $result->value(), $issuer));
        self::assertSame(IdentityMatch::Mismatched, IdentityMatch::compare($standard, $result->value(), rtrim($issuer, '/')));
        $this->expectException(InvalidDocument::class);
        $standard->publicationPath($document, 'https://other.example');
    }

    public function testStaticPublicationRequiresRootIssuer(): void
    {
        $standard = Standard::JwtVcIssuer;
        $document = $standard->provide(['issuer' => self::ORIGIN . '/tenant/'] + self::URI);
        $this->expectException(UnsupportedPublication::class);
        PublicationPlan::path($standard, $document, self::ORIGIN, ValidationProfile::Strict);
    }

    public function testIssuerAndKeyUrlHaveIndependentRequirements(): void
    {
        $standard = Standard::JwtVcIssuer;
        $document = $standard->provide(['issuer' => self::ORIGIN, 'jwks_uri' => 'http://web:8081/keys']);
        self::assertSame('jwks_uri', $standard->validate($document)->issues[0]->path);
        foreach (ValidationProfile::cases() as $profile) {
            self::assertFalse($standard->validate($standard->provide(self::URI), profile: $profile)->isValid());
            self::assertSame($profile !== ValidationProfile::Strict, $standard->validate($document, profile: $profile)->isValid());
        }
    }

    public function testHttpPreview(): void
    {
        $standard = Standard::JwtVcIssuer;
        foreach (['localhost', '127.0.0.1', '[::1]', 'web'] as $host) {
            $origin = "http://$host:8081";
            $document = $standard->provide(['issuer' => $origin . '/', 'jwks_uri' => $origin . '/keys']);
            self::assertFalse($standard->validate($document)->isValid());
            foreach ([ValidationProfile::Development, ValidationProfile::Testing] as $profile) {
                $validation = $standard->validate($document, profile: $profile);
                self::assertTrue($validation->isValid());
                self::assertCount(2, $validation->issues);
                self::assertSame($standard->path(), $standard->publicationPath($document, $origin, $profile));
            }
        }
    }

    public function testInvalidSourcesAreRejectedWithoutEchoingKeys(): void
    {
        $standard = Standard::JwtVcIssuer;
        $inline = ['jwks' => ['keys' => [self::KEY]]];
        foreach (ValidationProfile::cases() as $profile) {
            foreach ([
                [], $inline + self::URI, ['jwks' => null] + self::URI, ['jwks' => ['keys' => []]],
                ['jwks' => ['keys' => [self::KEY + ['d' => 'secret-value']]]],
                ['jwks' => ['keys' => [['kty' => 'oct', 'k' => 'secret-value']]]],
                ['jwks_uri' => "https://example.com/\n"], ['jwks_uri' => 'https://user@example.com/'],
                ['jwks_uri' => 'https://example.com/#fragment'],
                ['issuer' => self::ORIGIN . '/a/../b'] + self::URI,
                ['issuer' => self::ORIGIN . '?x'] + self::URI,
                ['issuer' => self::ORIGIN . '#x'] + self::URI,
            ] as $input) {
                $fields = $input + ['issuer' => self::ORIGIN];
                $result = $standard->validate($standard->provide($fields), profile: $profile);
                self::assertFalse($result->isValid());
                self::assertStringNotContainsString('secret-value', json_encode($result, \JSON_THROW_ON_ERROR));
                $wire = (new JsonDocumentParser($standard, $profile))->parse(json_encode($fields, \JSON_THROW_ON_ERROR), new ParseContext());
                self::assertSame(ParseOutcome::Invalid, $wire->outcome);
            }
        }
    }

    public function testEncodedSizeLimit(): void
    {
        $standard = Standard::JwtVcIssuer;
        $fields = ['issuer' => self::ORIGIN] + self::URI;
        $length = \strlen($standard->render($standard->provide($fields))->body);
        $fields['jwks_uri'] .= str_repeat('a', 262144 - $length);
        self::assertSame(262144, \strlen($standard->render($standard->provide($fields))->body));
        $fields['jwks_uri'] .= 'a';
        self::assertSame('document_too_large', $standard->validate($standard->provide($fields))->issues[0]->code);
    }
}
