<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Wire;

use Alianet\WellKnown\Document\Severity;
use InvalidArgumentException;

final readonly class Diagnostic
{
    /**
     * @param literal-string $message
     * @param literal-string $reference
     */
    public function __construct(
        public ParseCode $code,
        public int $line,
        public string $message,
        public string $reference,
        public Severity $severity = Severity::Error,
    ) {
        if ($line < 1 || $message === '' || $reference === '') {
            throw new InvalidArgumentException('Invalid diagnostic.');
        }
    }
}
