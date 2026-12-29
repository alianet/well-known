<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Wire;

use Alianet\WellKnown\Document\Severity;

enum HeaderRequirement: string
{
    case Required = 'required';
    case Recommended = 'recommended';
    case Optional = 'optional';

    public function missingSeverity(): ?Severity
    {
        return match ($this) {
            self::Required => Severity::Error,
            self::Recommended => Severity::Warning,
            self::Optional => null,
        };
    }
}
