<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

interface WebFingerProvider
{
    /** Look up public information within the tenant that owns this provider. */
    public function find(string $resource): ?WebFingerRecord;
}
