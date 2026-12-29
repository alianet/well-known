<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Wire;

use Alianet\WellKnown\Wire\Model\JsonValue;
use SensitiveParameter;

/** Structural profile assessment only; not a cryptographic trust decision. */
final readonly class JwkSetAssessment
{
    use Redacted;

    /**
     * @param list<JsonValue> $keys Original nodes in source order, excluding skipped keys.
     * @internal Constructed by the JWKS profile after the global secret scan.
     */
    public function __construct(#[SensitiveParameter] private array $keys) {}

    /** @return list<JsonValue> */
    public function keys(): array
    {
        return $this->keys;
    }
}
