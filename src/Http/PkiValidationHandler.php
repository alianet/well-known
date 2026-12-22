<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

interface PkiValidationHandler
{
    /** Return the active CA proof for this exact origin and filename, or null. */
    public function lookup(Origin $origin, string $filename): ?PkiProof;
}
