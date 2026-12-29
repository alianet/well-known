<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Wire;

/** @internal Per assessment: one unit per digit plus one per existing 13-bit limb updated. */
final class Base58Budget
{
    public const int CEILING = 1000000;

    private int $remaining = self::CEILING;
    private bool $exceeded = false;

    public function spend(int $units): bool
    {
        if ($this->exceeded || $units > $this->remaining) {
            $this->exceeded = true;
            return false;
        }
        $this->remaining -= $units;

        return true;
    }

    public function exceeded(): bool
    {
        return $this->exceeded;
    }
}
