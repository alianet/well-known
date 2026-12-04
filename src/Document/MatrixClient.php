<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

use Alianet\WellKnown\Http\EndpointUri;
use Alianet\WellKnown\Http\Origin;

/** @internal */
final class MatrixClient
{
    public static function encode(Fields $fields, ValidationProfile $profile): string
    {
        $fields->only('homeserver', 'identity_server');
        $data = ['m.homeserver' => ['base_url' => self::baseUrl($fields, 'homeserver', $profile)]];
        if ($fields->has('identity_server')) {
            $data['m.identity_server'] = ['base_url' => self::baseUrl($fields, 'identity_server', $profile)];
        }

        return json_encode($data, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);
    }

    private static function baseUrl(Fields $fields, string $key, ValidationProfile $profile): string
    {
        $url = $fields->string($key);
        $pattern = '~\A(https?://[^/]+)(?:/[a-z0-9._\~!$&\x27()*+,;=:@/%-]*)?\z~i';
        $origin = preg_match($pattern, $url, $parts) === 1 ? Origin::tryFromString($parts[1]) : null;
        if ($origin === null || !EndpointUri::hasAbsoluteUriSyntax($url)) {
            $fields->fail($key, 'invalid_base_url', 'Expected a Matrix HTTP(S) base URL without credentials, query or fragment.');
        }

        if ($origin->scheme === 'http') {
            $message = 'The strict Matrix client publication policy requires an HTTPS base URL.';
            if ($profile === ValidationProfile::Strict) {
                $fields->fail($key, 'invalid_base_url', $message);
            }

            $fields->warn($key, 'insecure_base_url', $message);
        }

        return $url;
    }
}
