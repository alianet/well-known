<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Wire;

use SensitiveParameter;

/** @internal RFC 9116 §4 framing only. */
final class OpenPgpEnvelope
{
    /**
     * @param list<string> $lines
     * @return array<int,string>|null Cleartext keyed by original zero-based line index.
     */
    public static function extract(#[SensitiveParameter] array $lines): ?array
    {
        $start = 1;
        while (preg_match('/^Hash: [A-Za-z0-9_-]+(?:, *[A-Za-z0-9_-]+)*$/D', $lines[$start] ?? '') === 1) {
            ++$start;
        }
        if ($start === 1 || ($lines[$start] ?? null) !== '') {
            return null;
        }
        return self::cleartext($lines, $start + 1);
    }

    /**
     * @param list<string> $lines
     * @return array<int,string>|null
     */
    private static function cleartext(#[SensitiveParameter] array $lines, int $start): ?array
    {
        $body = [];
        for ($i = $start; isset($lines[$i]); ++$i) {
            $line = $lines[$i];
            if ($line === '-----BEGIN PGP SIGNATURE-----') {
                return self::signature($lines, $i + 1) ? $body : null;
            }
            if (str_starts_with($line, '-') && !str_starts_with($line, '- ')) {
                return null;
            }
            $body[$i] = str_starts_with($line, '- ') ? substr($line, 2) : $line;
        }

        return null;
    }

    /** @param list<string> $lines */
    private static function signature(#[SensitiveParameter] array $lines, int $i): bool
    {
        while (preg_match('/^[A-Za-z0-9_-]+: [\t -~]*$/D', $lines[$i] ?? '') === 1) {
            ++$i;
        }
        if (($lines[$i] ?? null) !== '') {
            return false;
        }
        return self::payload($lines, $i + 1);
    }

    /** @param list<string> $lines */
    private static function payload(#[SensitiveParameter] array $lines, int $i): bool
    {
        $first = $i;
        while (preg_match('~^[A-Za-z0-9+/]+={0,2}$~D', $lines[$i] ?? '') === 1) {
            ++$i;
        }
        if ($i === $first) {
            return false;
        }
        if (preg_match('~^=[A-Za-z0-9+/]{4}$~D', $lines[$i] ?? '') === 1) {
            ++$i;
        }

        return $i === \count($lines) - 1 && $lines[$i] === '-----END PGP SIGNATURE-----';
    }
}
