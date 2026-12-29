<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

use Alianet\WellKnown\Http\EndpointUri;
use Alianet\WellKnown\Http\Origin;

/** @internal */
final class PrivateTokenIssuerDirectory
{
    /**
     * Code points marked RESERVED in the IANA Privacy Pass Token Type registry.
     * They are set aside so peers can confirm unknown types are ignored and MUST
     * NOT carry a real key, so a directory publishing one is malformed.
     */
    private const array RESERVED = [
        0x0000, 0x02AA, 0x1132, 0x2E96, 0x3CD3, 0x4473, 0x5A63, 0x6D32, 0x7F3F,
        0x8D07, 0x916B, 0xA6A4, 0xBEAB, 0xC3F3, 0xDA42, 0xE944, 0xF057,
    ];

    /** @return array<string, mixed> */
    public static function data(Fields $fields, ValidationProfile $profile): array
    {
        $fields->only('issuer-request-uri', 'token-keys');
        $uri = self::requestUri($fields, $profile);
        $keys = [];
        foreach ($fields->list('token-keys') as $index => $item) {
            $key = $fields->record($item, "token-keys.$index");
            $key->only('token-type', 'token-key', 'not-before');
            $type = $key->int('token-type');
            if ($type < 0 || $type > 65535 || \in_array($type, self::RESERVED, true)) {
                $key->fail('token-type', 'invalid_token_type', 'Expected a two-octet token type that is not reserved.');
            }

            $entry = ['token-type' => $type, 'token-key' => self::publicKey($key, $type)];
            if ($key->has('not-before')) {
                $entry['not-before'] = $key->int('not-before');
                if ($entry['not-before'] < 0) {
                    $key->fail('not-before', 'invalid_timestamp', 'Expected non-negative Unix seconds.');
                }
            }

            $keys[] = $entry;
        }

        return ['issuer-request-uri' => $uri, 'token-keys' => $keys];
    }

    private static function requestUri(Fields $fields, ValidationProfile $profile): string
    {
        $uri = $fields->string('issuer-request-uri');
        $origin = self::requestOrigin($fields, $uri);
        if ($origin?->scheme === 'http') {
            $message = 'Strict publication requires an HTTPS issuer request URL.';
            if ($profile === ValidationProfile::Strict) {
                $fields->fail('issuer-request-uri', 'insecure_uri', $message);
            }

            $fields->warn('issuer-request-uri', 'insecure_uri', $message);
        }

        return $uri;
    }

    private static function requestOrigin(Fields $fields, string $uri): ?Origin
    {
        $absolute = preg_match('~\Ahttps?://[^/?#]+~i', $uri, $authority) === 1;
        $origin = $absolute ? Origin::tryFromString($authority[0]) : null;
        if (
            str_contains($uri, '#') || str_starts_with($uri, '//')
            || ($absolute ? $origin === null : preg_match('~^[^/?]*:~', $uri) === 1)
            || !EndpointUri::hasAbsoluteUriSyntax($absolute ? $uri : 'relative:' . $uri)
            || strpbrk(substr($uri, \strlen($authority[0] ?? '')), '[]') !== false
        ) {
            $fields->fail('issuer-request-uri', 'invalid_uri', 'Expected an HTTP(S) URL or local relative reference without a fragment.');
        }

        return $origin;
    }

    private static function publicKey(Fields $fields, int $type): string
    {
        $value = $fields->string('token-key');
        $bytes = \strlen($value) <= 512 ? base64_decode(strtr($value, '-_', '+/'), true) : false;
        // Types 1 and 2 have defined key encodings. Any other allowed type is
        // carried opaquely (the RFC 9578 §8.2 Token Type registry is extensible),
        // so only the padded base64url transfer encoding is checked for those.
        if (
            $bytes === false || strtr(base64_encode($bytes), '+/', '-_') !== $value
            || ($type === PrivacyPassTokenType::Voprf->value && preg_match('/\A[\x02\x03].{48}\z/s', $bytes) !== 1)
            || ($type === PrivacyPassTokenType::BlindRsa->value && !self::rsaKey($bytes))
        ) {
            $fields->fail('token-key', 'invalid_key', 'Expected a padded base64url public key for the specified token type.');
        }

        // Types 1 and 2 are framed above, which also proves the bytes are a public
        // key. Any other type is opaque: Core cannot know its encoding, so it serves
        // the padded base64url verbatim and cannot verify the material is public.
        // The publisher is responsible for supplying a genuine public key.
        return $value;
    }

    private static function rsaKey(string $bytes): bool
    {
        // RFC 9578 §6.5 SPKI with SHA-384, MGF1(SHA-384) and 48-byte salt.
        $algorithm = '303d06092a864886f70d01010a3030a00d300b0609608648016503040202'
            . 'a11a301806092a864886f70d010108300b0609608648016503040202a203020130';
        $hex = bin2hex($bytes);
        if (preg_match('/0282010100[89a-f][0-9a-f]{510}[13579bdf]02([0-9a-f]{2})((?:[0-9a-f]{2}){1,8})\z/', $hex, $parts) !== 1) {
            return false;
        }

        $length = intdiv(\strlen($parts[2]), 2);
        $exponent = hexdec($parts[2]);
        $rsa = self::der('30', $parts[0]);
        $spki = self::der('30', $algorithm . self::der('03', '00' . $rsa));

        return $hex === $spki && hexdec($parts[1]) === $length
            && $exponent >= 3 && preg_match('/^(?=00[89a-f]|0[1-9a-f]|[1-7]).*[13579bdf]$/', $parts[2]) === 1;
    }

    /** Wrap a hex-encoded RSA-2048 payload in its long-form DER header. */
    private static function der(string $tag, string $payload): string
    {
        return $tag . \sprintf('82%04x', intdiv(\strlen($payload), 2)) . $payload;
    }
}
