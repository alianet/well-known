<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

interface AppSpecificStore
{
    public function lookup(Origin $origin, string $name): ?AppSpecificFile;
}
