<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\InvalidDocument;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use PHPUnit\Framework\TestCase;

final class GnapAsRsTest extends TestCase
{
    private const array BASE = ['grant_request_endpoint' => 'https://EXAMPLE.com:443/a/grant?tenant=1'];

    public function testDiscovery(): void
    {
        $standard = Standard::GnapAsRs;
        $fields = self::BASE + [
            'introspection_endpoint' => 'https://other.example/check',
            'resource_registration_endpoint' => 'https://example.com/register',
            'token_formats_supported' => ['jwt-signed', 'jwt-encrypted', 'macaroon', 'biscuit', 'zcap'],
            'key_proofs_supported' => ['httpsig', 'mtls', 'jwsd', 'jws'],
        ];
        foreach (ValidationProfile::cases() as $profile) {
            $document = $standard->provide($fields);
            self::assertSame('/.well-known/gnap-as-rs', $standard->publicationPath($document, 'https://example.com', $profile));
            $result = $standard->render($document, profile: $profile);
            self::assertSame('application/json', $result->mediaType);
            self::assertSame($fields, json_decode($result->body, true, flags: \JSON_THROW_ON_ERROR));
            foreach (['localhost', '127.0.0.1', '[::1]', 'auth'] as $host) {
                $origin = "http://$host:8080";
                $local = $standard->provide(['grant_request_endpoint' => "$origin/grant"]);
                $validation = $standard->validate($local, profile: $profile);
                self::assertSame($profile !== ValidationProfile::Strict, $validation->isValid());
                self::assertCount(1, $validation->issues);
            }
            foreach (['https://other.example', 'https://example.com:8443', 'http://example.com'] as $origin) {
                try {
                    $standard->contextualPath($document, $origin, $profile);
                    self::fail('Mismatched origin accepted.');
                } catch (InvalidDocument $error) {
                    self::assertSame('origin_mismatch', $error->issue->code);
                }
            }
        }
    }

    public function testInvalidFields(): void
    {
        $standard = Standard::GnapAsRs;
        foreach (ValidationProfile::cases() as $profile) {
            foreach ([
                [], ['unknown' => 'secret'], ['grant_request_endpoint' => '/grant'],
                ['grant_request_endpoint' => 'https://example.com/#'],
                ['introspection_endpoint' => 'https://user:secret@example.com'],
                ['introspection_endpoint' => 'https://example.com/?token=secret'],
                ['introspection_endpoint' => 'https://example.com/-----BEGIN%20PRIVATE%20KEY-----secret'],
                ['resource_registration_endpoint' => 'https://example.com/%0a'],
                ['resource_registration_endpoint' => "https://example.com/\rsecret"],
                ['token_formats_supported' => []], ['key_proofs_supported' => []],
                ['token_formats_supported' => ['jwt']], ['key_proofs_supported' => ['HTTPSIG']],
                ['key_proofs_supported' => ['-----BEGIN PRIVATE KEY-----secret']],
            ] as $invalid) {
                $document = $standard->provide($invalid === [] ? [] : $invalid + self::BASE);
                $result = $standard->validate($document, profile: $profile);
                self::assertFalse($result->isValid());
                self::assertStringNotContainsString('secret', $result->issues[0]->message);
            }
        }
    }

    public function testSizeLimit(): void
    {
        $standard = Standard::GnapAsRs;
        $length = \strlen($standard->render($standard->provide(self::BASE))->body);
        foreach ([262144, 262145] as $size) {
            $url = self::BASE['grant_request_endpoint'] . str_repeat('a', $size - $length);
            $document = $standard->provide(['grant_request_endpoint' => $url]);
            self::assertSame($size === 262144, $standard->validate($document)->isValid());
        }
    }
}
