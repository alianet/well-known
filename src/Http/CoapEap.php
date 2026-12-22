<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

final class CoapEap
{
    public const string ID = 'coap-eap';
    public const string REFERENCE = 'https://www.rfc-editor.org/rfc/rfc9820.html#section-3.2';
    public const string MEDIA_TYPE = 'application/coap-eap';
    public const string NOTICE = 'CoAP-EAP requires an external CoAP authenticator. '
        . 'The CoAP POST trigger uses No-Response and a relative URI. No HTTP route, proxy or static file is supported.';

    public static function path(): ServicePath
    {
        return new ServicePath(self::ID);
    }
}
