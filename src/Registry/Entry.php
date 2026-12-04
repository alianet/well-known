<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Registry;

use InvalidArgumentException;

final readonly class Entry
{
    public const SUPPORT_LEVEL = 'L0';

    public function __construct(
        public string $suffix,
        public Category $category,
        public string $reference,
        public ?Status $status = null,
        public string $controller = '',
        public string $relatedInformation = '',
        public string $dateRegistered = '',
        public string $dateModified = '',
    ) {
        // RFC 3986 segment-nz. This catalog value must not be used as a filesystem path.
        if (preg_match("/\\A(?:[a-zA-Z0-9._~!$&'()*+,;=:@-]|%[a-fA-F0-9]{2})+\\z/", $suffix) !== 1) {
            throw new InvalidArgumentException('Invalid registry suffix.');
        }
    }
}
