<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

use SensitiveParameter;

interface EstHandler
{
    /** Authenticate, authorize and validate the EST payload. Request and success bodies use wire base64. */
    public function handle(#[SensitiveParameter] EndpointContext $request, ?string $label, string $operation): EndpointResult;
}
