<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

interface NiHandler
{
    /** Return public bytes, a safe redirect target or null for a missing object. */
    public function lookup(Origin $origin, string $algorithm, string $digest): NiObject|string|null;
}
