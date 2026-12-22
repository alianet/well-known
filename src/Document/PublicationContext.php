<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

/** @internal */
final readonly class PublicationContext
{
    public function __construct(
        public Document $document,
        public string $origin,
        public ValidationProfile $profile,
    ) {}
}
