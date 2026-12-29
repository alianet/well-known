<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Wire;

use SensitiveParameter;

/** @internal RFC 8017 A.1.1: exactly two positive INTEGERs in a DER SEQUENCE. */
final class RsaPublicDer
{
    public static function valid(#[SensitiveParameter] string $bytes): bool
    {
        $offset = 0;
        $sequence = self::element($bytes, $offset, 0x30);
        if ($sequence === null || $offset !== \strlen($bytes)) {
            return false;
        }
        $offset = 0;
        for ($i = 0; $i < 2; ++$i) {
            $integer = self::element($sequence, $offset, 0x02);
            if ($integer === null || !self::positive($integer)) {
                return false;
            }
        }

        return $offset === \strlen($sequence);
    }

    private static function positive(#[SensitiveParameter] string $integer): bool
    {
        if ($integer === '' || (\ord($integer[0]) & 128) !== 0 || $integer === "\x00") {
            return false;
        }

        return $integer[0] !== "\x00" || (\ord($integer[1]) & 128) !== 0;
    }

    private static function element(#[SensitiveParameter] string $bytes, int &$offset, int $tag): ?string
    {
        if (!isset($bytes[$offset + 1]) || \ord($bytes[$offset++]) !== $tag) {
            return null;
        }
        $length = \ord($bytes[$offset++]);
        if ($length >= 128) {
            $count = $length & 127;
            // Text ceiling bounds DER below 64 KiB; larger length fields cannot fit.
            if ($count < 1 || $count > 2 || !isset($bytes[$offset + $count - 1]) || $bytes[$offset] === "\x00") {
                return null;
            }
            $length = 0;
            for ($i = 0; $i < $count; ++$i) {
                $length = ($length << 8) | \ord($bytes[$offset++]);
            }
            if ($length < 128) {
                return null;
            }
        }
        if ($length > \strlen($bytes) - $offset) {
            return null;
        }
        $value = substr($bytes, $offset, $length);
        $offset += $length;

        return $value;
    }
}
