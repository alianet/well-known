<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Wire;

/** @internal RFC 5646 §§2.1–2.2. Syntax only, without registry lookups. */
final class LanguageTag
{
    // Regular grandfathered tags already match the ordinary grammar.
    private const array IRREGULAR = [
        'en-gb-oed', 'i-ami', 'i-bnn', 'i-default', 'i-enochian', 'i-hak', 'i-klingon', 'i-lux',
        'i-mingo', 'i-navajo', 'i-pwn', 'i-tao', 'i-tay', 'i-tsu', 'sgn-be-fr', 'sgn-be-nl', 'sgn-ch-de',
    ];

    private const string TAG = '/^(?:[a-z]{2,3}(?:-[a-z]{3}){0,3}|[a-z]{4,8})'
        . '(?:-[a-z]{4})?(?:-[a-z]{2}|-[0-9]{3})?'
        . '(?<variants>(?:-(?:[a-z0-9]{5,8}|[0-9][a-z0-9]{3}))*+)'
        . '(?<extensions>(?:-[0-9a-wy-z](?:-[a-z0-9]{2,8})++)*+)'
        . '(?:-x(?:-[a-z0-9]{1,8})++)?$/D';

    public static function valid(string $tag): bool
    {
        $tag = strtolower($tag);
        if (str_starts_with($tag, 'x-')) {
            return preg_match('/^x(?:-[a-z0-9]{1,8})++$/D', $tag) === 1;
        }
        if (\in_array($tag, self::IRREGULAR, true)) {
            return true;
        }
        if (preg_match(self::TAG, $tag, $parts) !== 1) {
            return false;
        }

        $variants = explode('-', $parts['variants']);
        preg_match_all('/-[a-z0-9](?=-)/', $parts['extensions'], $singletons);

        return \count($variants) === \count(array_unique($variants))
            && \count($singletons[0]) === \count(array_unique($singletons[0]));
    }
}
