<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

use Alianet\WellKnown\Http\EndpointUri;
use Alianet\WellKnown\Http\Origin;
use SensitiveParameter;

/** @internal Shared consumer service-reference policy, not the ORD publication policy. */
final class ServiceReference
{
    public static function validReference(#[SensitiveParameter] string $url, ValidationProfile $profile): bool
    {
        // Check a temporary absolute URL without resolving or rewriting the published reference.
        $absolute = match (true) {
            str_starts_with($url, '//') => 'https:' . $url,
            preg_match('~^[^/?#]*:~', $url) === 1 => $url,
            default => 'https://example.invalid/' . $url,
        };
        $origin = preg_match('~^(https?://[^/?#]+)[^#\[\]]*$~iD', $absolute, $parts) === 1
            ? Origin::tryFromString($parts[1]) : null;
        return $origin !== null && EndpointUri::hasAbsoluteUriSyntax($absolute)
            && ($profile !== ValidationProfile::Strict || $origin->scheme === 'https')
            && !self::containsCredentials($url);
    }

    private static function containsCredentials(#[SensitiveParameter] string $url): bool
    {
        $decoded = rawurldecode($url);

        return stripos($decoded, 'PRIVATE KEY-----') !== false
            || preg_match('/[?&;](?:access_token|token|password|client_secret|api_key)=/i', $decoded) === 1;
    }
}
