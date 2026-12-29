<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

use SensitiveParameter;

/** @internal */
final class PublicKeys
{
    /** @return array{keys: list<array<string, string>>} */
    public static function data(Fields $fields): array
    {
        $fields->only('keys');
        $keys = [];
        foreach ($fields->list('keys') as $index => $value) {
            $keys[] = self::key($fields->record($value, "keys.$index"));
        }

        return ['keys' => $keys];
    }

    /** @return array<string, string> */
    public static function key(Fields $key): array
    {
        $type = $key->string('kty');
        foreach (['d', 'p', 'q', 'dp', 'dq', 'qi', 'oth', 'k'] as $privateMember) {
            if (!$key->has($privateMember)) {
                continue;
            }

            $key->fail($privateMember, 'private_jwk', 'Public JWK Sets must exclude private key material.');
        }

        $parameters = self::parameters($key, $type);
        $key->only('kty', 'kid', 'use', 'alg', ...$parameters);
        $public = ['kty' => $type];
        foreach ($parameters as $parameter) {
            $member = self::member($key, $type, $parameter);
            $public[$parameter] = $member;
        }

        foreach (['kid', 'use', 'alg'] as $optional) {
            if (!$key->has($optional)) {
                continue;
            }

            $public[$optional] = $key->string($optional);
        }

        return $public;
    }

    public static function decode(#[SensitiveParameter] string $member): ?string
    {
        $decoded = base64_decode(strtr($member, '-_', '+/'), true);

        return $decoded !== false && $member === rtrim(strtr(base64_encode($decoded), '+/', '-_'), '=')
            ? $decoded : null;
    }

    /** @return list<string> */
    private static function parameters(Fields $key, string $type): array
    {
        return match ($type) {
            'RSA' => ['n', 'e'],
            'EC' => ['crv', 'x', 'y'],
            'OKP' => ['crv', 'x'],
            'oct' => $key->fail('kty', 'private_jwk', 'Symmetric keys cannot be published.'),
            default => $key->fail('kty', 'unsupported_jwk_type', 'Unsupported public key type.'),
        };
    }

    private static function member(Fields $key, string $type, string $parameter): string
    {
        $member = $key->string($parameter);
        if ($parameter === 'crv') {
            $curves = $type === 'EC' ? ['P-256', 'P-384', 'P-521'] : ['Ed25519', 'Ed448', 'X25519', 'X448'];
            if (!\in_array($member, $curves, true)) {
                $key->fail($parameter, 'unsupported_curve', 'Unsupported elliptic curve.');
            }
        } else {
            if (self::decode($member) === null) {
                $key->fail($parameter, 'invalid_base64url', 'Expected unpadded base64url key material.');
            }
        }

        return $member;
    }
}
