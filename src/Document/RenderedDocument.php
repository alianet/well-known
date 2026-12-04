<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

final readonly class RenderedDocument
{
    public function __construct(public string $mediaType, public string $body) {}
}
