<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

interface CmpHandler
{
    /** Authenticate and validate the DER PKIMessage before acting on the requested profile and operation. */
    public function handle(EndpointContext $request, ?string $profile, ?string $operation): EndpointResult;
}
