<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Publication;

use Alianet\WellKnown\Capability\PublicationMode;
use Alianet\WellKnown\Document\Severity;
use Alianet\WellKnown\Document\ValidationIssue;
use Alianet\WellKnown\Document\ValidationProfile;

final readonly class PublicationAssessment
{
    public AssessmentStatus $deploymentReadiness;

    /** @param list<ValidationIssue> $issues */
    public function __construct(
        public string $id,
        public PublicationMode $mode,
        public ValidationProfile $profile,
        public AssessmentStatus $document,
        public AssessmentStatus $origin,
        public AssessmentStatus $publication,
        public AssessmentStatus $strictLocalChecks,
        public array $issues,
        public ?string $path = null,
    ) {
        $this->deploymentReadiness = AssessmentStatus::NotEvaluated;
    }

    public function hasWarnings(): bool
    {
        foreach ($this->issues as $issue) {
            if ($issue->severity === Severity::Warning) {
                return true;
            }
        }

        return false;
    }
}
