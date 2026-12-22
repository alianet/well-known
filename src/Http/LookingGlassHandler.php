<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

use SensitiveParameter;

interface LookingGlassHandler
{
    /**
     * Return a JSend envelope. For errors, supply an HTTP error code in "code".
     *
     * @param array<string, int|string> $parameters
     * @return array<string, mixed>
     */
    public function handle(Origin $origin, string $command, #[SensitiveParameter] array $parameters): array;
}
