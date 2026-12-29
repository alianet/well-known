<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Wire;

/** Receiver interpretation, independent of the lossless JSON tree. Null means unknown. */
final readonly class GpcAssessment
{
    use Redacted;

    public function __construct(public ?bool $support, public ?string $lastUpdate) {}
}
