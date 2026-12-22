<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

interface CyclicTriggerHandler
{
    /** Decide whether to run work for this origin. Throw on failure. */
    public function trigger(string $origin): void;
}
