<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

final readonly class ValidationResult
{
    /**
     * @var list<ValidationIssue>
     */
    public array $issues;

    public function __construct(ValidationIssue ...$issues)
    {
        $this->issues = array_values($issues);
    }

    public function isValid(): bool
    {
        foreach ($this->issues as $issue) {
            if ($issue->severity === Severity::Error) {
                return false;
            }
        }

        return true;
    }
}
