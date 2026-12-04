<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Publication;

use Alianet\WellKnown\Capability\PublicationMode;
use Alianet\WellKnown\Capability\ResourceCapability;
use Alianet\WellKnown\Capability\ResourceCatalog;
use Alianet\WellKnown\Document\Document;
use Alianet\WellKnown\Document\InvalidDocument;
use Alianet\WellKnown\Document\Severity;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationIssue;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\EndpointUri;
use Alianet\WellKnown\Http\Origin;
use Alianet\WellKnown\Http\Route;
use Alianet\WellKnown\StaticPublishing\PublicationPlan;
use DateTimeImmutable;

final class PublicationAssessor
{
    public static function document(
        Document $document,
        ?string $origin = null,
        PublicationMode $mode = PublicationMode::Static,
        ValidationProfile $profile = ValidationProfile::Strict,
        ?DateTimeImmutable $now = null,
    ): PublicationAssessment {
        $standard = Standard::tryFrom($document->endpoint);
        $capability = ResourceCatalog::get($document->endpoint);
        if ($standard === null || $capability === null) {
            return self::unsupported($document->endpoint, $mode, $profile, $capability);
        }

        $now ??= new DateTimeImmutable();
        $validation = $standard->validate($document, $now, $profile);
        $validity = $validation->isValid() ? AssessmentStatus::Accepted : AssessmentStatus::Invalid;
        $issues = $validation->issues;
        $strictIssues = $profile !== ValidationProfile::Strict && $validation->isValid()
            ? $standard->validate($document, $now)->issues : [];
        self::appendDeviations($issues, $strictIssues);

        return self::context($capability, $mode, $profile, $origin, $validity, $issues, $document);
    }

    public static function route(
        Route $route,
        string $origin,
        ?string $location = null,
        ValidationProfile $profile = ValidationProfile::Strict,
    ): PublicationAssessment {
        $mode = $route->isRedirect() ? PublicationMode::Redirect : PublicationMode::Dynamic;
        $capability = ResourceCatalog::get($route->value);
        if ($capability === null || $capability->standard !== null) {
            return self::unsupported($route->value, $mode, $profile, $capability);
        }

        $issues = [];
        if ($route->isRedirect() && ($location === null || !EndpointUri::isSafeRedirectTarget($location))) {
            $issues[] = new ValidationIssue(
                'invalid_redirect_target',
                Severity::Error,
                'location',
                'Expected an HTTPS or root-relative discovery redirect target.',
                $capability->specificationReference,
            );
        }

        return self::context($capability, $mode, $profile, $origin, AssessmentStatus::NotEvaluated, $issues);
    }

    /** @param list<ValidationIssue> $issues */
    private static function context(
        ResourceCapability $capability,
        PublicationMode $mode,
        ValidationProfile $profile,
        ?string $origin,
        AssessmentStatus $documentStatus,
        array $issues,
        ?Document $document = null,
    ): PublicationAssessment {
        if (!\in_array($mode, $capability->publicationModes(), true)) {
            return self::unsupported($capability->id, $mode, $profile, $capability, $documentStatus, $issues);
        }

        $originStatus = $status = AssessmentStatus::NotEvaluated;
        $path = null;
        if ($origin !== null) {
            $originStatus = self::checkOrigin($capability, $origin, $profile, $issues);
            $status = AssessmentStatus::Invalid;
            if ($originStatus === AssessmentStatus::Accepted && !self::hasErrors($issues)) {
                [$path, $status] = self::checkPath($capability, $document, $origin, $mode, $profile, $issues);
            }
        }

        $strict = match (true) {
            $issues !== [] => AssessmentStatus::Invalid,
            $origin === null => AssessmentStatus::NotEvaluated,
            default => AssessmentStatus::Accepted,
        };

        return new PublicationAssessment(
            $capability->id,
            $mode,
            $profile,
            $documentStatus,
            $originStatus,
            $status,
            $strict,
            $issues,
            $path,
        );
    }

    /** @param list<ValidationIssue> $issues */
    private static function checkOrigin(
        ResourceCapability $capability,
        string $origin,
        ValidationProfile $profile,
        array &$issues,
    ): AssessmentStatus {
        $parsed = Origin::tryFromString($origin);
        if ($parsed === null) {
            $issues[] = new ValidationIssue(
                'invalid_origin',
                Severity::Error,
                '',
                'Expected an HTTP or HTTPS origin with a valid host and port.',
                $capability->specificationReference,
            );
            return AssessmentStatus::Invalid;
        }

        $issue = $capability->publicationOriginIssue($parsed, $profile);
        if ($issue !== null) {
            $issues[] = $issue;
        }

        return $issue?->severity === Severity::Error ? AssessmentStatus::Invalid : AssessmentStatus::Accepted;
    }

    /**
     * @param list<ValidationIssue> $issues
     * @return array{?string, AssessmentStatus}
     */
    private static function checkPath(
        ResourceCapability $capability,
        ?Document $document,
        string $origin,
        PublicationMode $mode,
        ValidationProfile $profile,
        array &$issues,
    ): array {
        $standard = $capability->standard;
        if ($standard === null || $document === null) {
            return [$capability->basePath, AssessmentStatus::Accepted];
        }

        try {
            $path = $mode === PublicationMode::Static
                ? PublicationPlan::path($standard, $document, $origin, $profile)
                : $standard->publicationPath($document, $origin, $profile);
        } catch (UnsupportedPublication $error) {
            $issues[] = $error->issue;
            return [null, AssessmentStatus::Unsupported];
        } catch (InvalidDocument $error) {
            $issues[] = $error->issue;
            return [null, AssessmentStatus::Invalid];
        }

        if ($profile !== ValidationProfile::Strict) {
            try {
                $standard->contextualPath($document, $origin, ValidationProfile::Strict);
            } catch (InvalidDocument $error) {
                self::appendDeviations($issues, [$error->issue]);
            }
        }

        return [$path, AssessmentStatus::Accepted];
    }

    /**
     * @param list<ValidationIssue> $issues
     * @param list<ValidationIssue> $strictIssues
     */
    private static function appendDeviations(array &$issues, array $strictIssues): void
    {
        foreach ($strictIssues as $issue) {
            $warning = new ValidationIssue($issue->code, Severity::Warning, $issue->path, $issue->message, $issue->reference);
            $existing = array_filter(
                $issues,
                static fn(ValidationIssue $candidate): bool => $candidate->path === $warning->path
                    && $candidate->message === $warning->message
                    && $candidate->reference === $warning->reference,
            );
            if ($existing !== []) {
                continue;
            }

            $issues[] = $warning;
        }
    }

    /** @param list<ValidationIssue> $issues */
    private static function hasErrors(array $issues): bool
    {
        foreach ($issues as $issue) {
            if ($issue->severity === Severity::Error) {
                return true;
            }
        }

        return false;
    }

    /** @param list<ValidationIssue> $issues */
    private static function unsupported(
        string $id,
        PublicationMode $mode,
        ValidationProfile $profile,
        ?ResourceCapability $capability,
        AssessmentStatus $document = AssessmentStatus::NotEvaluated,
        array $issues = [],
    ): PublicationAssessment {
        $issues[] = new ValidationIssue(
            'unsupported_publication_mode',
            Severity::Error,
            '',
            'The resource has no managed publication in the requested mode.',
            $capability->specificationReference ?? '',
        );

        return new PublicationAssessment(
            $id,
            $mode,
            $profile,
            $document,
            AssessmentStatus::NotEvaluated,
            AssessmentStatus::Unsupported,
            AssessmentStatus::NotEvaluated,
            $issues,
        );
    }
}
