<?php

declare(strict_types=1);

namespace Alianet\WellKnown\StaticPublishing;

use RuntimeException;
use Throwable;

final class PublicationFailed extends RuntimeException
{
    /**
     * @param list<Change> $applied Changes applied to disk during this call.
     * @param list<Change> $conflicts Conflicts found during preflight.
     */
    public function __construct(
        string $message,
        public readonly array $applied = [],
        public readonly array $conflicts = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
