<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

use SensitiveParameter;

/** @internal */
final class HobaRegistration
{
    /** @return array<string, string>|null */
    public static function parse(#[SensitiveParameter] string $body): ?array
    {
        if (substr_count($body, '&') > 4 || preg_match('/%(?![0-9a-f]{2})/i', $body) !== 0) {
            return null;
        }
        $fields = [];
        foreach (explode('&', $body) as $pair) {
            [$name, $value] = array_map('urldecode', explode('=', $pair, 2) + [1 => '']);
            if (isset($fields[$name]) || !self::validField($name, $value)) {
                return null;
            }
            $fields[$name] = $value;
        }

        return isset($fields['pub']) ? $fields : null;
    }

    public static function validBase64Url(#[SensitiveParameter] string $value): bool
    {
        $bytes = base64_decode(strtr($value, '-_', '+/'), true);
        if ($bytes === false || $bytes === '' || stripos($bytes, 'PRIVATE KEY-----') !== false) {
            return false;
        }
        $encoded = strtr(base64_encode($bytes), '+/', '-_');

        return $value === $encoded || $value === rtrim($encoded, '=');
    }

    private static function validField(string $name, #[SensitiveParameter] string $value): bool
    {
        return match ($name) {
            'pub' => self::publicKey($value),
            'kidtype', 'didtype' => preg_match('/\A[0-9]+\z/', $value) === 1,
            'kid' => self::validBase64Url($value),
            'did' => $value !== '' && preg_match('/\p{Cc}/u', $value) === 0 && stripos($value, 'PRIVATE KEY-----') === false,
            default => false,
        };
    }

    private static function publicKey(#[SensitiveParameter] string $pem): bool
    {
        if (preg_match('/\A-----BEGIN (RSA )?PUBLIC KEY-----\r?\n([A-Za-z0-9+\/=\r\n]+)\r?\n-----END (?(1)RSA )PUBLIC KEY-----(?:\r?\n)?\z/', $pem, $match) !== 1) {
            return false;
        }
        $data = str_replace(["\r", "\n"], '', $match[2]);
        $bytes = base64_decode($data, true);

        return $bytes !== false && $bytes !== '' && base64_encode($bytes) === $data && stripos($bytes, 'PRIVATE KEY-----') === false;
    }
}
