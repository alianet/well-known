<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

use SensitiveParameter;

interface HobaHandler
{
    /**
     * Verify credentials and origin, manage keys and sessions, and issue fresh challenges.
     * @param array<string, string> $fields Decoded registration fields, empty for other operations.
     */
    public function handle(#[SensitiveParameter] EndpointContext $request, string $operation, #[SensitiveParameter] array $fields): EndpointResult;
}
