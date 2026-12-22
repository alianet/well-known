<?php

declare(strict_types=1);

namespace Alianet\WellKnown\StaticPublishing;

use Alianet\WellKnown\Capability\ResourceCatalog;
use Alianet\WellKnown\Document\Configuration;
use Alianet\WellKnown\Document\Definitions;
use Alianet\WellKnown\Document\Document;
use Alianet\WellKnown\Document\RenderedDocument;
use Alianet\WellKnown\Document\Severity;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationIssue;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Origin;
use Alianet\WellKnown\Http\ResponsePolicy;
use Alianet\WellKnown\Publication\UnsupportedPublication;
use DateTimeImmutable;
use LogicException;

final readonly class PublicationPlan
{
    /**
     * @param array<string, RenderedDocument> $files Paths relative to the public root.
     * @param array<string, ResponsePolicy> $responsePolicies Policies indexed by the same paths.
     */
    private function __construct(
        public string $origin,
        public array $files,
        public array $responsePolicies,
    ) {}

    public static function fromConfiguration(
        Configuration $configuration,
        string $origin,
        ?DateTimeImmutable $now = null,
        ValidationProfile $profile = ValidationProfile::Strict,
    ): self {
        Origin::fromString($origin);

        $now ??= new DateTimeImmutable();
        $files = [];
        $policies = [];
        foreach ($configuration->documents as $id => $document) {
            $standard = Standard::from($id);
            $rendered = $standard->render($document, $now, $profile);
            $path = self::path($standard, $document, $origin, $profile);
            $key = substr($path, 1);
            $resource = ResourceCatalog::get($id) ?? throw new LogicException('Missing resource descriptor.');
            $files[$key] = $rendered;
            $policies[$key] = ResponsePolicy::forResource($resource, $document);
        }

        ksort($files, \SORT_STRING);
        ksort($policies, \SORT_STRING);
        return new self($origin, $files, $policies);
    }

    /** Resolve the URI path supported by the static planner. */
    public static function path(Standard $standard, Document $document, string $origin, ValidationProfile $profile): string
    {
        $path = $standard->publicationPath($document, $origin, $profile);
        if ($path !== $standard->path()) {
            throw new UnsupportedPublication($standard->id(), new ValidationIssue(
                'unsupported_static_path',
                Severity::Error,
                Definitions::get($standard)->identifier,
                'Use HTTP publishing for discovery identifiers with a path.',
                $standard->reference(),
            ));
        }

        return $path;
    }
}
