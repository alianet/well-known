<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Wire;

/** Comparison of already parsed values; never parses or validates HTTP syntax. */
enum HeaderValueComparison: string
{
    /** Exactly one actual value must equal one expected alternative, byte for byte. */
    case SingleExact = 'single_exact';

    /** Exactly one actual value must equal one alternative, ignoring ASCII case only. */
    case SingleAsciiInsensitive = 'single_ascii_insensitive';

    /** Each expected value must occur as a complete actual token, byte for byte. Extras are allowed. */
    case AllExact = 'all_exact';

    /** Each expected value must occur as a complete actual token, ignoring ASCII case. Extras are allowed. */
    case AllAsciiInsensitive = 'all_ascii_insensitive';

    /**
     * Empty expectations always impose no value constraint, independently of field presence.
     * No trimming, splitting, unquoting, URI normalization, substring or wildcard matching occurs.
     *
     * @param list<string> $expected
     * @param list<string> $actual
     */
    public function matches(array $expected, array $actual): bool
    {
        if ($expected === []) {
            return true;
        }
        $single = $this === self::SingleExact || $this === self::SingleAsciiInsensitive;
        if ($single && \count($actual) !== 1) {
            return false;
        }
        if ($this === self::SingleAsciiInsensitive || $this === self::AllAsciiInsensitive) {
            $expected = array_map(strtolower(...), $expected);
            $actual = array_map(strtolower(...), $actual);
        }
        if ($single) {
            return \in_array($actual[0], $expected, true);
        }
        foreach ($expected as $token) {
            if (!\in_array($token, $actual, true)) {
                return false;
            }
        }

        return true;
    }
}
