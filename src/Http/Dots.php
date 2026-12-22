<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

final class Dots
{
    public const string ID = 'dots';
    public const string REFERENCE = 'https://www.rfc-editor.org/rfc/rfc9132.html#section-4.2';
    public const string MEDIA_TYPE = 'application/dots+cbor';
    public const string NOTICE = 'DOTS requires an external CoAP signal channel for DDoS mitigation, session configuration and heartbeats. '
        . 'No HTTP route, proxy or static file is supported.';

    /** Operation prefix only. The external server handles any further Uri-Path options. */
    public static function path(): ServicePath
    {
        return new ServicePath(self::ID, [new PathParameter('operation', 'mitigate|config|hb')]);
    }
}
