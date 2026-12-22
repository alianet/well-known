<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

interface BrskiHandler
{
    /** Authenticate the peer, validate artifacts and decide the result for this origin. */
    public function handle(string $operation, EndpointContext $request): EndpointResult;
}
