<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

use InvalidArgumentException;

final readonly class GenidDescription
{
    public const int MAX_BYTES = 1048576;

    public function __construct(public string $body, public string $mediaType = 'text/turtle')
    {
        if (
            $body === '' || \strlen($body) > self::MAX_BYTES
            || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F-\x9F]/u', $body) !== 0
            || stripos($body, 'PRIVATE KEY-----') !== false
            || !\in_array($mediaType, ['text/turtle', 'application/ld+json', 'application/n-triples', 'application/rdf+xml'], true)
        ) {
            throw new InvalidArgumentException('Invalid RDF description or unsupported media type.');
        }
    }
}
