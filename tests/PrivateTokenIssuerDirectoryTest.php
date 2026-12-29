<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\PrivacyPassTokenType;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use PHPUnit\Framework\TestCase;

final class PrivateTokenIssuerDirectoryTest extends TestCase
{
    private const array KEY = ['token-type' => 1, 'token-key' => 'A6qHyiK-iwU3jrHHHvMgrXRuHTtii6ebmFn3QeCCVCo4VQLyXb9VKWw6VF44cnYKtw=='];

    // Public SPKI from RFC 9578 §4.
    private const string RSA = 'MIIBUjA9BgkqhkiG9w0BAQowMKANMAsGCWCGSAFlAwQCAqEaMBgGCSqGSIb3DQEBCDALBglghkgBZQMEAgKiAwIBMAOCAQ8AMIIB'
        . 'CgKCAQEAmKHGAMyeoJt1pj3n7xTtqAPr_DhZAPhJM7Pc8ENR2BzdZwPTTF7KFKms5wt-mL01at0SC-cdBuIj6WYK8Ovz0AyaBuvT'
        . 'vW6SKCh7ZPXEqCGRsq5I0nthREtrYkGo113oMVPVp3sy4VHPgzd8KdzTLGzOrjiUOsSFWbjf21iaVjXJ2VdwdS-8O-430wkucYjG'
        . 'eOJwi8rWx_ZkcHtav0S67Q_SlExJel6nyRzpuuID9OQm1nxfs1Z4PhWBzt93T2ozTnda3OklF5n0pIXD6bttmTekIw_8Xx2LMis0'
        . 'jfJ1QL99aA-muXRFN4ZUwORrF7cAcCUD_-56_6fh9s34FmqBGwIDAQAB';

    public function testKnownTokenTypes(): void
    {
        self::assertSame(1, PrivacyPassTokenType::Voprf->value);
        self::assertSame(2, PrivacyPassTokenType::BlindRsa->value);
        self::assertSame('Privately verifiable token using VOPRF (P-384, SHA-384)', PrivacyPassTokenType::Voprf->description());
        self::assertSame('Publicly verifiable token using Blind RSA (2048-bit, SHA-384)', PrivacyPassTokenType::BlindRsa->description());
    }

    public function testRotationAndTransport(): void
    {
        $standard = Standard::PrivateTokenIssuerDirectory;
        $keys = [
            self::KEY + ['not-before' => 100], self::KEY + ['not-before' => 0],
            ['token-type' => 2, 'token-key' => self::RSA],
            // An unassigned type is published opaquely: encoding checked, bytes unparsed.
            ['token-type' => 3, 'token-key' => 'AQIDBA=='],
            ['token-type' => 65535, 'token-key' => 'AQIDBA=='],
        ];
        foreach (ValidationProfile::cases() as $profile) {
            foreach (['../issue%20here?a=b', '/issue', 'https://issuer.example/request'] as $uri) {
                $fields = ['issuer-request-uri' => $uri, 'token-keys' => $keys];
                $result = $standard->render($standard->provide($fields), profile: $profile);
                self::assertSame('application/private-token-issuer-directory', $result->mediaType);
                self::assertSame($fields, json_decode($result->body, true, flags: \JSON_THROW_ON_ERROR));
            }

            $local = $standard->provide(['issuer-request-uri' => 'http://issuer:8080/request', 'token-keys' => $keys]);
            $validation = $standard->validate($local, profile: $profile);
            self::assertSame($profile !== ValidationProfile::Strict, $validation->isValid());
            self::assertCount(1, $validation->issues);
        }
    }

    public function testRejectMalformedDirectories(): void
    {
        $standard = Standard::PrivateTokenIssuerDirectory;
        $valid = ['issuer-request-uri' => '/request', 'token-keys' => [self::KEY]];
        $secret = '-----BEGIN PRIVATE KEY-----';
        $invalid = [['token-keys' => []], ['issuer-request-uri' => '/' . str_repeat('a', 262144)]];
        foreach (["/a\nb", '/%0D', '/%ab%', 'javascript:foo', '//issuer', 'https://user@issuer', '/issue#fragment'] as $uri) {
            $invalid[] = ['issuer-request-uri' => $uri];
        }
        foreach ([
            // Out of the two-octet range, and reserved code points (0x0000, 0x02AA).
            ['token-type' => -1], ['token-type' => 65536], ['token-type' => 0], ['token-type' => 0x02AA],
            ['token-type' => '1'], ['token-type' => 2], ['not-before' => -1],
            ['not-before' => 0.5], ['token-key' => $secret], ['token-key' => base64_encode($secret)],
            ['token-key' => rtrim(self::KEY['token-key'], '=')], ['token-key' => '!!!='],
            ['token-key' => self::RSA, 'token-type' => 1], ['private' => $secret],
        ] as $override) {
            $invalid[] = ['token-keys' => [self::KEY, $override + self::KEY]];
        }

        foreach (ValidationProfile::cases() as $profile) {
            foreach ($invalid as $changes) {
                $result = $standard->validate($standard->provide($changes + $valid), profile: $profile);
                self::assertFalse($result->isValid());
                self::assertStringNotContainsString($secret, $result->issues[0]->message);
            }
        }
    }
}
