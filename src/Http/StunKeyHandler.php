<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

interface StunKeyHandler
{
    /** Verify the current TLS client certificate and its authorization for this exact tuple. */
    public function authorizeClientCertificate(Origin $origin, string $service, string $name): bool;

    /** @return array{key: string, kid: string, exp: int} Raw 32-byte A256GCM key and Unix expiry. */
    public function issue(Origin $origin, string $service, string $name): array;
}
