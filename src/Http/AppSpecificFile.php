<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

use InvalidArgumentException;

final readonly class AppSpecificFile
{
    public const int MAX_BYTES = 1048576;

    public function __construct(public string $body, public string $mediaType = 'application/octet-stream')
    {
        if (
            \strlen($body) > self::MAX_BYTES
            || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $body) !== 0
            || stripos($body, 'PRIVATE KEY-----') !== false
            || !\in_array($mediaType, ['application/octet-stream', 'application/json', 'text/plain'], true)
        ) {
            throw new InvalidArgumentException('Invalid application file or unsupported media type.');
        }
    }
}
