<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

use SensitiveParameter;

/** @internal */
final class Terraform
{
    /** @return array<array-key, mixed>|string */
    public static function encode(#[SensitiveParameter] Fields $fields, ValidationProfile $profile): array|string
    {
        $fields->only('services');
        $services = $fields->map('services');
        if ($services === []) {
            return "{}\n";
        }

        $map = $fields->object('services');
        foreach (array_keys($services) as $id) {
            if (!\is_string($id) || preg_match('/^[a-z][a-z0-9-]*\.v[1-9][0-9]*$/D', $id) !== 1) {
                $fields->fail('services', 'invalid_service', 'Expected a versioned Terraform service ID such as modules.v1.');
            }
            if ($id === 'login.v1') {
                self::login($map->object($id), $profile);
            } else {
                self::url($map, $id, $profile);
            }
        }

        return $services;
    }

    public static function validReference(#[SensitiveParameter] string $url, ValidationProfile $profile): bool
    {
        return ServiceReference::validReference($url, $profile);
    }

    private static function login(#[SensitiveParameter] Fields $login, ValidationProfile $profile): void
    {
        $login->only('client', 'grant_types', 'authz', 'token', 'ports');
        $login->string('client', '/^[ -~]+$/D');
        if ($login->has('grant_types') && $login->list('grant_types') !== ['authz_code']) {
            $login->fail('grant_types', 'unsupported_grant', 'Only the authorization code grant is supported.');
        }
        self::url($login, 'authz', $profile);
        self::url($login, 'token', $profile);
        if (!$login->has('ports')) {
            return;
        }

        $ports = $login->list('ports');
        if (
            \count($ports) === 2 && \is_int($ports[0]) && \is_int($ports[1])
            && $ports[0] >= 1 && $ports[1] <= 65535 && $ports[0] <= $ports[1]
        ) {
            return;
        }

        $login->fail('ports', 'invalid_ports', 'Expected an inclusive TCP port range from 1 to 65535.');
    }

    private static function url(#[SensitiveParameter] Fields $fields, #[SensitiveParameter] string $key, ValidationProfile $profile): void
    {
        if (self::validReference($fields->string($key), $profile)) {
            return;
        }

        $fields->fail($key, 'invalid_url', 'Expected a relative reference or secure service URL without credentials or fragment.');
    }

}
