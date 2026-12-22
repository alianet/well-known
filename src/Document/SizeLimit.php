<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

/** @internal */
final readonly class SizeLimit
{
    public function __construct(
        private int $bytes,
        private string $message = 'The document exceeds its size limit.',
    ) {}

    public function check(Fields $fields, string $body): void
    {
        if (\strlen($body) <= $this->bytes) {
            return;
        }

        $fields->fail('', 'document_too_large', $this->message);
    }
}
