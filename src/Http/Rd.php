<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

final class Rd
{
    public const string ID = 'rd';
    public const string REFERENCE = 'https://www.rfc-editor.org/rfc/rfc9176.html#section-5.1';
    public const string URI_TEMPLATE = '/.well-known/rd{?ep,d,lt,extra-attrs*}';
    public const string NOTICE = 'CoRE Resource Directory simple registration requires an external CoAP service. '
        . 'Send an empty CoAP POST to ' . self::URI_TEMPLATE . ' without base. '
        . 'RFC 9176 section 4 excludes HTTP for simple registration. No HTTP route, proxy or static file is supported.';

    public static function path(): ServicePath
    {
        return new ServicePath(self::ID);
    }
}
