<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

interface ServiceProvider
{
    public function definition(): ServiceDefinition;

    /** @param array<string, string> $parameters */
    public function handle(EndpointContext $request, array $parameters): EndpointResult;
}
