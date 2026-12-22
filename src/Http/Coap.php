<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

use InvalidArgumentException;

final class Coap
{
    public const string ID = 'coap';
    public const string REFERENCE = 'https://www.rfc-editor.org/rfc/rfc8323.html#section-4.1';
    public const string NOTICE = 'CoAP requires an external WebSocket server negotiating Sec-WebSocket-Protocol: coap.';

    public static function path(): ServicePath
    {
        return new ServicePath(self::ID);
    }

    public static function upstream(Origin $origin, mixed $target): Origin
    {
        $upstream = \is_string($target) ? Origin::tryFromString($target) : null;
        if ($upstream === null || $upstream->key() === $origin->key()) {
            throw new InvalidArgumentException('Use a separate HTTP or HTTPS origin for the CoAP WebSocket handshake.');
        }

        return $upstream;
    }
}
