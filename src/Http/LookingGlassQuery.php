<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

use SensitiveParameter;

/** @internal */
final class LookingGlassQuery
{
    /**
     * @param array<string, string> $path
     * @param array<string, int|string> $query
     */
    public static function validTarget(array $path, array $query): bool
    {
        if (isset($path['number'])) {
            return !isset($query['router']) && !isset($query['routerindex']);
        }
        if (isset($path['host'])) {
            return filter_var($path['host'], \FILTER_VALIDATE_IP) !== false || EndpointUri::dnsHost($path['host']);
        }
        if (!isset($path['addr'])) {
            return true;
        }

        return filter_var($path['addr'], \FILTER_VALIDATE_IP) !== false
            && (int) ($path['prefix'] ?? 0) <= (str_contains($path['addr'], ':') ? 128 : 32);
    }

    /** @return array<string, int|string>|null */
    public static function parse(#[SensitiveParameter] string $raw): ?array
    {
        if (\strlen($raw) > 1024) {
            return null;
        }
        $query = [];
        foreach ($raw === '' ? [] : explode('&', $raw) as $pair) {
            $parts = explode('=', $pair, 2);
            $name = strtolower(rawurldecode($parts[0]));
            if (!isset($parts[1]) || isset($query[$name])) {
                return null;
            }
            $value = strtolower(rawurldecode($parts[1]));
            if (!self::valid($name, $value)) {
                return null;
            }
            $query[$name] = \in_array($name, ['routerindex', 'runtime'], true) ? (int) $value : $value;
        }
        unset($query['random']);

        return isset($query['router'], $query['routerindex']) ? null : $query;
    }

    /**
     * @param array<string, string> $path
     * @param array<string, int|string> $query
     * @return array<string, int|string>
     */
    public static function arguments(array $path, array $query): array
    {
        foreach (['number', 'prefix'] as $name) {
            if (!isset($path[$name])) {
                continue;
            }
            $query[$name] = (int) $path[$name];
            unset($path[$name]);
        }
        if (!isset($query['router'])) {
            $query['routerindex'] ??= $query['number'] ?? 0;
        }

        return $path + $query + ['protocol' => '1,1', 'runtime' => 30, 'format' => 'text/plain'];
    }

    private static function valid(string $name, string $value): bool
    {
        return match ($name) {
            'protocol' => self::protocol($value),
            'router', 'vrf' => preg_match('/\A[a-z0-9][a-z0-9._-]{0,252}\z/', $value) === 1 && !str_contains($value, '..'),
            'routerindex', 'runtime' => preg_match('/\A(?:0|[1-9][0-9]{0,8})\z/', $value) === 1,
            'random' => preg_match('/\A[a-z0-9._~-]{0,255}\z/', $value) === 1,
            'format' => preg_match('~\A[a-z0-9][a-z0-9.+-]*/[a-z0-9][a-z0-9.+-]*(?:,[a-z0-9][a-z0-9.+-]*/[a-z0-9][a-z0-9.+-]*)*\z~', $value) === 1,
            default => false,
        };
    }

    private static function protocol(string $value): bool
    {
        return preg_match('/\A([1-9][0-9]{0,4})(?:,([1-9][0-9]{0,2}))?\z/', $value, $parts) === 1
            && (int) $parts[1] < 65535 && (int) ($parts[2] ?? 0) < 255;
    }
}
