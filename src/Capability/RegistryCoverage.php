<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Capability;

use Alianet\WellKnown\Registry\Registry;

final readonly class RegistryCoverage
{
    /** @param list<string> $missing */
    private function __construct(
        public int $total,
        public int $handled,
        public array $missing,
    ) {}

    public static function forRegistry(Registry $registry): self
    {
        $handled = [];
        foreach (ResourceCatalog::all() as $resource) {
            if ($resource->registrationSuffix === null || $resource->handlingKind === null) {
                continue;
            }

            $handled[$resource->registrationSuffix] = true;
        }

        $total = 0;
        $missing = [];
        foreach ($registry->all() as $entry) {
            if ($entry->status === null || $registry->removedOn($entry->suffix) !== null) {
                continue;
            }

            ++$total;
            if (isset($handled[$entry->suffix])) {
                continue;
            }

            $missing[] = $entry->suffix;
        }

        return new self($total, $total - \count($missing), $missing);
    }
}
