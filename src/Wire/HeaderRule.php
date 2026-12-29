<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Wire;

/** One field or a parameter/directive on a present field. Values are parsed tokens, never raw header lines. */
final readonly class HeaderRule
{
    /**
     * @param list<string> $values Expected alternatives or required tokens, interpreted by $comparison. Empty imposes no value constraint.
     */
    public function __construct(
        public string $name,
        public HeaderRequirement $requirement,
        public string $reference,
        public array $values = [],
        public ?string $parameter = null,
        public HeaderValueComparison $comparison = HeaderValueComparison::SingleAsciiInsensitive,
    ) {}

    /**
     * Compare parsed values of a present field/parameter. Presence and HTTP syntax are separate checks.
     *
     * @param list<string> $actual Single value or list tokens as specified by $comparison.
     */
    public function matchesValues(array $actual): bool
    {
        return $this->comparison->matches($this->values, $actual);
    }
}
