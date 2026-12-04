<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

interface EndpointDefinition
{
    public function id(): string;

    public function path(): string;

    public function mediaType(): string;
}
