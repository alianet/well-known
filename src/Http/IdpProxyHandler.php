<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

interface IdpProxyHandler
{
    /** Return trusted JavaScript for this configured protocol, or null if unavailable. */
    public function script(Origin $origin, string $protocol): ?string;
}
