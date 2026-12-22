<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\Severity;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use PHPUnit\Framework\TestCase;

final class PrivacySandboxAttestationsTest extends TestCase
{
    private const string BODY = <<<'JSON'
        {
          "attestation_parser_version": 1, "attestation_version": "2",
          "privacy_policy": "https://example.com/privacy", "ownership_token": "sample",
          "issued_seconds_since_epoch": "1700000000", "expiry_seconds_since_epoch": 1800000000,
          "enrollment_id": "demo", "platform_attestations": [{"topics_api":[{"example":true}]}]
        }
        JSON;

    public function testSuppliedBytesAndBoundaries(): void
    {
        $standard = Standard::PrivacySandboxAttestations;
        $limit = str_pad(self::BODY . "\r\n", 262144);
        $fields = ['mediaType' => 'application/json', 'content' => $limit];
        foreach (ValidationProfile::cases() as $profile) {
            $document = $standard->provide($fields);
            $result = $standard->validate($document, profile: $profile);
            self::assertTrue($result->isValid());
            self::assertSame(['deprecated_registration'], array_column($result->issues, 'code'));
            self::assertSame($limit, $standard->render($document, profile: $profile)->body);
            self::assertSame(
                $profile === ValidationProfile::Strict ? Severity::Error : Severity::Warning,
                $standard->publicationOriginIssue('http://localhost:8080', $profile)?->severity,
            );
            foreach ([
                $limit . ' ', '{', '[]', '{}', self::BODY . "\x00",
                str_replace('https://', 'javascript:', self::BODY),
                str_replace('https://', 'https://user:password@', self::BODY),
                str_replace('[{"topics_api":[{"example":true}]}]', '[]', self::BODY),
                str_replace('[{"topics_api":[{"example":true}]}]', '[false]', self::BODY),
                str_replace('1700000000', '-1', self::BODY),
                str_replace('ownership_token', 'missing', self::BODY),
                str_replace('platform_attestations', 'missing', self::BODY),
                str_replace('"sample"', 'false', self::BODY),
                str_replace('sample', '\u0000', self::BODY),
                str_replace('sample', '-----BEGIN PR\u0049VATE KEY-----', self::BODY),
                str_replace('"demo"', '"demo","enrollment_id":"other"', self::BODY),
                str_replace('"example":true', '"kty":"RSA","d":"sensitive"', self::BODY),
            ] as $invalid) {
                $bad = $standard->provide(['content' => $invalid] + $fields);
                $result = $standard->validate($bad, profile: $profile);
                self::assertFalse($result->isValid());
                self::assertStringNotContainsString('sensitive', $result->issues[0]->message);
                self::assertStringNotContainsString('PRIVATE KEY', $result->issues[0]->message);
            }
        }
    }
}
