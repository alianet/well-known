<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

final readonly class ValidationIssue
{
    public function __construct(
        public string $code,
        public Severity $severity,
        public string $path,
        public string $message,
        public string $reference,
    ) {}
}
