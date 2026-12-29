<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Wire;

use SensitiveParameter;

/** Bounded retention only. No syntax, provenance or authenticity assessment. */
final readonly class OpaqueFile
{
    use Redacted;

    private function __construct(#[SensitiveParameter] private string $bytes) {}

    public static function retain(#[SensitiveParameter] string $bytes, ParseLimits $limits = new ParseLimits()): ?self
    {
        return \strlen($bytes) <= $limits->maxBytes ? new self($bytes) : null;
    }

    public function bytes(): string
    {
        return $this->bytes;
    }
}
