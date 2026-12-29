<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

use Alianet\WellKnown\Http\EndpointUri;
use Alianet\WellKnown\Http\Origin;

/** @internal */
final class JwtVcIssuer
{
    /** @return array<string, mixed> */
    public static function data(Fields $fields, ValidationProfile $profile): array
    {
        $fields->only('issuer', 'jwks', 'jwks_uri');
        $issuer = Discovery::identifier($fields, 'issuer', $profile);
        if (strncasecmp($issuer, 'http://', 7) === 0) {
            $fields->warn('issuer', 'invalid_identifier', 'SD-JWT VC requires an HTTPS issuer.');
        }
        if ($fields->has('jwks') === $fields->has('jwks_uri')) {
            $fields->fail('jwks', 'key_source', 'Specify exactly one of jwks and jwks_uri.');
        }
        if ($fields->has('jwks')) {
            return ['issuer' => $issuer, 'jwks' => PublicKeys::data($fields->object('jwks'))];
        }

        $url = $fields->string('jwks_uri');
        preg_match('~\Ahttps?://[^/?#]+~i', $url, $authority);
        $origin = Origin::tryFromString($authority[0] ?? '');
        if ($origin === null || !EndpointUri::hasAbsoluteUriSyntax($url) || str_contains($url, '#')) {
            $fields->fail('jwks_uri', 'invalid_https_url', 'Expected an HTTP(S) URL without credentials or a fragment.');
        }
        if ($origin->scheme === 'http') {
            $message = 'SD-JWT VC requires an HTTPS JWK Set URL.';
            if ($profile === ValidationProfile::Strict) {
                $fields->fail('jwks_uri', 'invalid_https_url', $message);
            }
            $fields->warn('jwks_uri', 'invalid_https_url', $message);
        }

        return ['issuer' => $issuer, 'jwks_uri' => $url];
    }
}
