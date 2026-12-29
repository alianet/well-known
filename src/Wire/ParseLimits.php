<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Wire;

use InvalidArgumentException;

final readonly class ParseLimits
{
    private const int BYTES = 262144;
    private const int DEPTH = 32;
    private const int ELEMENTS = 8192;

    public function __construct(
        public int $maxBytes = self::BYTES,
        public int $maxDepth = self::DEPTH,
        public int $maxElements = self::ELEMENTS,
    ) {
        if ($maxBytes < 1 || $maxBytes > self::BYTES
            || $maxDepth < 1 || $maxDepth > self::DEPTH
            || $maxElements < 1 || $maxElements > self::ELEMENTS) {
            throw new InvalidArgumentException('Parse limits must be positive and within profile ceilings.');
        }
    }
}
