<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

interface OhttpGatewayHandler
{
    /** Serialized public configurations (RFC 9458 §3.2). */
    public function keyConfigurations(Origin $origin): string;

    /** Return a headerless 200 with encapsulated bytes or an empty outer error. */
    public function encapsulateResponse(Origin $origin, string $request): EndpointResult;
}
