<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

final readonly class EndpointContext
{
    /**
     * The adapter supplies a trusted origin and the original, undecoded request path.
     *
     * @param array<string, list<string>> $headers
     */
    public function __construct(
        public string $origin,
        public string $method,
        public string $path,
        public string $rawQuery = '',
        public array $headers = [],
        public string $body = '',
    ) {}
}
