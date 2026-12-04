<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

interface DocumentProvider
{
    /** @param array<array-key, mixed> $fields */
    public function provide(array $fields): Document;
}
