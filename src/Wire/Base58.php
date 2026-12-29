<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Wire;

use SensitiveParameter;

/** @internal Bounded base58btc conversion; no cryptographic operations. */
final class Base58
{
    public const int MAX_TEXT = 3544;
    private const string ALPHABET = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';

    public static function decode(#[SensitiveParameter] string $text, Base58Budget $budget): ?string
    {
        // Three base58 digits per step, little-endian 13-bit limbs. The largest
        // intermediate is 58^3 * 8192 - 1 = 1598357503, safe even on 32-bit PHP.
        $limbs = [];
        $length = \strlen($text);
        for ($i = 1; $i < $length; $i += 3) {
            $digits = min(3, $length - $i);
            if (!$budget->spend($digits + \count($limbs))) {
                return null;
            }
            $carry = 0;
            $factor = 1;
            for ($k = 0; $k < $digits; ++$k) {
                $digit = strpos(self::ALPHABET, $text[$i + $k]);
                if ($digit === false) {
                    return null;
                }
                $carry = 58 * $carry + $digit;
                $factor *= 58;
            }
            foreach ($limbs as &$limb) {
                $carry += $factor * $limb;
                $limb = $carry & 8191;
                $carry >>= 13;
            }
            unset($limb);
            while ($carry > 0) {
                $limbs[] = $carry & 8191;
                $carry >>= 13;
            }
        }

        return str_repeat("\x00", strspn($text, '1', 1)) . self::bytes($limbs);
    }

    /** @param list<int> $limbs */
    private static function bytes(array $limbs): string
    {
        $bytes = '';
        $buffer = 0;
        $bits = 0;
        foreach ($limbs as $limb) {
            $buffer |= $limb << $bits;
            $bits += 13;
            while ($bits >= 8) {
                $bytes .= \chr($buffer & 255);
                $buffer >>= 8;
                $bits -= 8;
            }
        }
        if ($bits > 0) {
            $bytes .= \chr($buffer);
        }

        return strrev(rtrim($bytes, "\x00"));
    }
}
