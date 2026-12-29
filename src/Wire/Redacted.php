<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Wire;

use LogicException;

/**
 * @internal Debugger convenience only: var_export, reflection and accessors expose state.
 * Serialization is rejected; this is not a general object export or logging policy.
 */
trait Redacted
{
    /** @return array{} */
    public function __debugInfo(): array
    {
        return [];
    }

    public function __serialize(): never
    {
        throw new LogicException('Sensitive wire data cannot be serialized.');
    }
}
