<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

final readonly class EndpointResult
{
    /** @param array<string, list<string>> $headers */
    public function __construct(
        public int $statusCode,
        public array $headers = [],
        public string $body = '',
    ) {}
}
