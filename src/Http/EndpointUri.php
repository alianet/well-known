<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

/** @internal */
final class EndpointUri
{
    public const int MAX_REDIRECT_LENGTH = 2048;

    public static function dnsHost(string $host): bool
    {
        return filter_var($host, \FILTER_VALIDATE_DOMAIN, \FILTER_FLAG_HOSTNAME) !== false
            && preg_match('/(?:^|\.)[a-z][a-z0-9-]*\z/i', $host) === 1;
    }

    /** Lexical checks for document fields. Callers apply their scheme and authority rules. */
    public static function hasAbsoluteUriSyntax(string $uri): bool
    {
        if (
            preg_match('~\A[a-z][a-z0-9+.-]*:[a-z0-9._\~:/?\#\[\]@!$&\x27()*+,;=%-]+\z~i', $uri) !== 1
            || preg_match('/%(?![0-9a-f]{2})|%(?:0[0-9a-f]|1[0-9a-f]|7f)/i', $uri) !== 0
            || substr_count($uri, '#') > 1
        ) {
            return false;
        }

        if (preg_match('~\Ahttps?:~i', $uri) === 1) {
            $host = parse_url($uri, \PHP_URL_HOST);

            return preg_match('~\Ahttps?://~i', $uri) === 1 && \is_string($host) && $host !== '';
        }

        return true;
    }

    /** Document URL profile for HTTPS links with a DNS hostname. */
    public static function isHttpsDnsDocumentUrl(string $uri): bool
    {
        if (!str_starts_with($uri, 'https://') || !self::hasAbsoluteUriSyntax($uri)) {
            return false;
        }

        $parts = parse_url($uri);
        if ($parts === false || !isset($parts['host'])) {
            return false;
        }

        return !isset($parts['user']) && !isset($parts['fragment'])
            && self::dnsHost($parts['host']) && ($parts['port'] ?? 443) > 0;
    }

    /** Local absolute path or HTTPS DNS URL suitable for a Location header. */
    public static function isSafeRedirectTarget(string $uri): bool
    {
        if (\strlen($uri) > self::MAX_REDIRECT_LENGTH) {
            return false;
        }

        $relative = str_starts_with($uri, '/') && !str_starts_with($uri, '//')
            && self::hasAbsoluteUriSyntax('https://example.invalid' . $uri);

        if (
            !$relative
            && (
                !self::isHttpsDnsDocumentUrl($uri)
                || preg_match('~\Ahttps://[^/?#]+~', $uri, $authority) !== 1
                || Origin::tryFromString($authority[0]) === null
            )
        ) {
            return false;
        }

        $path = parse_url($uri, \PHP_URL_PATH);

        if ($path === null) {
            return !str_contains($uri, '#');
        }

        // Restrict path syntax so browser and server normalization cannot change the destination.
        return \is_string($path) && !str_contains($uri, '#') && !str_contains($path, '//')
            && preg_match('~\A/[a-z0-9._\~!$&()*+,=:@/-]*\z~i', $path) === 1
            && preg_match('~(?:\A|/)\.{1,2}(?:/|\z)|\A/\.well-known(?:/|\z)~i', $path) === 0;
    }

    public static function matrixServer(string $server): bool
    {
        if (preg_match('/\A(\[[0-9a-f:.]+\]|[a-z0-9.-]+)(?::([0-9]{1,5}))?\z/i', $server, $parts) !== 1) {
            return false;
        }

        $host = $parts[1];
        $validHost = str_starts_with($host, '[')
            ? filter_var(substr($host, 1, -1), \FILTER_VALIDATE_IP, \FILTER_FLAG_IPV6) !== false
            : self::dnsHost($host) || filter_var($host, \FILTER_VALIDATE_IP, \FILTER_FLAG_IPV4) !== false;
        $port = (int) ($parts[2] ?? 8448);

        return $validHost && $port >= 1 && $port <= 65535;
    }
}
