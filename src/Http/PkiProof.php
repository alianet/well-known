<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

use InvalidArgumentException;
use SensitiveParameter;

final readonly class PkiProof
{
    public const int MAX_BYTES = 16384;

    public function __construct(
        public Origin $origin,
        public string $filename,
        #[SensitiveParameter]
        public string $body,
        #[SensitiveParameter]
        private string $token,
    ) {
        if (
            \strlen($body) > self::MAX_BYTES || preg_match('/[^\x20-\x7e\n]/', str_replace("\r\n", "\n", $body)) !== 0
            || stripos($body, 'PRIVATE KEY') !== false
            || \strlen($token) > self::MAX_BYTES || preg_match('/\A[!-~]+\z/', $token) !== 1 || !str_contains($body, $token)
        ) {
            throw new InvalidArgumentException('Invalid CA proof.');
        }
    }

    public function matches(Origin $origin, string $filename, EndpointContext $request): bool
    {
        if ($origin->key() !== $this->origin->key() || $filename !== $this->filename) {
            return false;
        }
        foreach ([$request->origin, $request->path, $request->rawQuery, ...array_keys($request->headers), ...array_merge(...array_values($request->headers))] as $part) {
            if (str_contains($part, $this->token) || str_contains(rawurldecode($part), $this->token)) {
                return false;
            }
        }

        return true;
    }
}
