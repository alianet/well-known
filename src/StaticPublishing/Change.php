<?php

declare(strict_types=1);

namespace Alianet\WellKnown\StaticPublishing;

final readonly class Change
{
    public function __construct(
        public string $path,
        public ChangeKind $kind,
        public ?string $recordedHash,
        public ?string $currentHash,
        public ?string $desiredHash,
    ) {}
}
