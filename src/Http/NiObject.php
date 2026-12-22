<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

use InvalidArgumentException;

final readonly class NiObject
{
    public const int MAX_BYTES = 1048576;

    public function __construct(public string $body, public string $mediaType = 'application/octet-stream')
    {
        if (
            \strlen($body) > self::MAX_BYTES || stripos($body, 'PRIVATE KEY-----') !== false
            || !\in_array($mediaType, ['application/octet-stream', 'text/plain'], true)
            || ($mediaType === 'text/plain' && preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F-\x9F]/u', $body) !== 0)
        ) {
            throw new InvalidArgumentException('Invalid ni object or unsupported media type.');
        }
    }
}
