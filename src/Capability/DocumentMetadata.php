<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Capability;

/** @internal */
final readonly class DocumentMetadata
{
    /**
     * @param 'basic'|'extended'|'complete-scoped'|'raw' $authoring
     * @param 'registered'|'registered-subpath'|'vendor'|'implementation-convention' $classification
     */
    public function __construct(
        public string $version,
        public string $authoring,
        public ?string $reference = null,
        public string $classification = 'registered',
        public ?string $parentSuffix = null,
    ) {}
}
