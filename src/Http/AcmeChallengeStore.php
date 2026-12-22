<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

interface AcmeChallengeStore
{
    /** Return the pre-provisioned key authorization for this origin and token, or null. */
    public function lookup(Origin $origin, string $token): ?string;
}
