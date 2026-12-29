<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Wire;

use SensitiveParameter;

/** @internal Public wire formats, not cryptographic key validation. See docs/wire.md. */
final class MultikeyFormat
{
    private const array LENGTHS = [
        0xe7 => 33, 0xea => 48, 0xeb => 96, 0xec => 32, 0xed => 32, 0xee => 144, 0xef => 32,
        0x1200 => 33, 0x1201 => 49, 0x1202 => 67, 0x1203 => 57, 0x1204 => 56, 0x1206 => 33,
        0x120b => 800, 0x120c => 1184, 0x120d => 1568, 0x120e => 1216,
        0x1210 => 1312, 0x1211 => 1952, 0x1212 => 2592,
        // Cryptid reference KeyData: scheme G1 uses a G2 point, and conversely.
        0x130c => 96, 0x130d => 48,
    ];

    public static function prefixLength(#[SensitiveParameter] string $bytes): ?int
    {
        for ($i = 0; $i < min(9, \strlen($bytes)); ++$i) {
            $byte = \ord($bytes[$i]);
            if ($byte < 128) {
                return $i > 0 && $byte === 0 ? null : $i + 1;
            }
        }

        return null;
    }

    public static function valid(int $codec, #[SensitiveParameter] string $material): ?bool
    {
        if ($codec === 0x1205) {
            return RsaPublicDer::valid($material);
        }
        $length = self::LENGTHS[$codec] ?? null;
        if ($length === null) {
            return null;
        }
        if (\strlen($material) !== $length) {
            return false;
        }
        if (\in_array($codec, [0xe7, 0x1200, 0x1201, 0x1202, 0x1206], true)) {
            return $material[0] === "\x02" || $material[0] === "\x03";
        }

        return true;
    }
}
