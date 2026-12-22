<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

interface GenidHandler
{
    /** Return a public description, a redirect target or null for an unknown identifier. */
    public function lookup(Origin $origin, string $id): GenidDescription|string|null;
}
