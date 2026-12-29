<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

use Alianet\WellKnown\Http\Origin;

/** @internal */
final class GnapAsRs
{
    private const string GRANT = 'grant_request_endpoint';
    private const array OPTIONAL_ENDPOINTS = ['introspection_endpoint', 'resource_registration_endpoint'];
    private const array REGISTRIES = [
        'token_formats_supported' => ['jwt-signed', 'jwt-encrypted', 'macaroon', 'biscuit', 'zcap'],
        'key_proofs_supported' => ['httpsig', 'mtls', 'jwsd', 'jws'],
    ];

    /** @return array<string, mixed> */
    public static function data(Fields $fields, ValidationProfile $profile): array
    {
        $fields->only(self::GRANT, ...self::OPTIONAL_ENDPOINTS, ...array_keys(self::REGISTRIES));
        $data = [];
        foreach ([self::GRANT, ...self::OPTIONAL_ENDPOINTS] as $key) {
            if ($key !== self::GRANT && !$fields->has($key)) {
                continue;
            }
            $data[$key] = self::endpoint($fields, $key, $profile);
        }
        foreach (self::REGISTRIES as $key => $allowed) {
            if (!$fields->has($key)) {
                continue;
            }
            $values = $fields->strings($key);
            foreach ($values as $index => $value) {
                if (\in_array($value, $allowed, true)) {
                    continue;
                }

                $fields->fail("$key.$index", 'invalid_format', 'Expected a registered GNAP value.');
            }
            $data[$key] = $values;
        }

        return $data;
    }

    public static function bind(Fields $fields, PublicationContext $context): void
    {
        $origin = self::origin($fields, self::GRANT, $fields->string(self::GRANT), $context->profile);
        if ($origin->key() === Origin::fromString($context->origin)->key()) {
            return;
        }

        $fields->fail(self::GRANT, 'origin_mismatch', 'The grant request endpoint must share the discovery origin.');
    }

    private static function endpoint(Fields $fields, string $key, ValidationProfile $profile): string
    {
        $url = $fields->string($key);
        if (self::origin($fields, $key, $url, $profile)->scheme === 'https') {
            return $url;
        }

        $fields->warn($key, 'invalid_https_url', 'GNAP endpoints require HTTPS.');

        return $url;
    }

    private static function origin(Fields $fields, string $key, string $url, ValidationProfile $profile): Origin
    {
        preg_match('~\Ahttps?://[^/?#]+~i', $url, $authority);
        $origin = Origin::tryFromString($authority[0] ?? '');
        if ($origin === null || !ServiceReference::validReference($url, $profile)) {
            $fields->fail($key, 'invalid_url', 'Expected an absolute URL without credentials or fragments. Strict GNAP requires HTTPS.');
        }

        return $origin;
    }
}
