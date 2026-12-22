<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

final class Edhoc
{
    public const string ID = 'edhoc';
    public const string REFERENCE = 'https://www.rfc-editor.org/rfc/rfc9528.html#appendix-A.2';
    public const string MEDIA_TYPE = 'application/edhoc+cbor-seq';
    public const string NOTICE = 'EDHOC key exchange requires an external CoAP service. '
        . 'CoAP POST uses application/cid-edhoc+cbor-seq for prefixed messages and ' . self::MEDIA_TYPE
        . ' for unprefixed messages. No HTTP route, proxy or static file is supported.';

    public static function path(): ServicePath
    {
        return new ServicePath(self::ID);
    }
}
