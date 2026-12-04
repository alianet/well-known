<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

use InvalidArgumentException;

final readonly class Origin
{
    private function __construct(
        public string $scheme,
        public string $host,
        public int $port,
        private string $normalizedHost,
    ) {}

    public static function fromString(string $origin): self
    {
        return self::tryFromString($origin)
            ?? throw new InvalidArgumentException('Expected an HTTP or HTTPS origin with a valid host and port.');
    }

    public static function tryFromString(string $origin): ?self
    {
        $pattern = '~\A(https?)://(\[[0-9a-f:.]+\]|[a-z0-9.-]+)(?::([1-9][0-9]{0,4}))?\z~iD';
        if (preg_match($pattern, $origin, $parts) !== 1) {
            return null;
        }

        $scheme = strtolower($parts[1]);
        $host = strtolower($parts[2]);
        $port = (int) ($parts[3] ?? ($scheme === 'https' ? 443 : 80));

        if ($port > 65535) {
            return null;
        }

        $normalizedHost = self::normalizeHost($host);

        return $normalizedHost === null ? null : new self($scheme, $host, $port, $normalizedHost);
    }

    public function isDnsHost(): bool
    {
        return !str_starts_with($this->host, '[')
            && filter_var($this->host, \FILTER_VALIDATE_IP, \FILTER_FLAG_IPV4) === false;
    }

    public function isQualifiedDnsHost(): bool
    {
        return $this->isDnsHost() && str_contains($this->host, '.');
    }

    /** Display serialization. Protocol identifiers retain their configured bytes. */
    public function canonical(): string
    {
        $defaultPort = $this->scheme === 'https' ? 443 : 80;

        return $this->scheme . '://' . $this->normalizedHost . ($this->port === $defaultPort ? '' : ':' . $this->port);
    }

    /** Comparison key for the scheme, normalized host and effective port. */
    public function key(): string
    {
        return $this->scheme . '://' . $this->normalizedHost . ':' . $this->port;
    }

    private static function normalizeHost(string $host): ?string
    {
        if (str_starts_with($host, '[')) {
            $address = inet_pton(substr($host, 1, -1));
            if ($address === false || \strlen($address) !== 16) {
                return null;
            }

            $literal = inet_ntop($address);

            return $literal === false ? null : '[' . $literal . ']';
        }

        if (filter_var($host, \FILTER_VALIDATE_IP, \FILTER_FLAG_IPV4) !== false) {
            return $host;
        }

        // Reject ambiguous browser IPv4 spellings, including bare integers and hexadecimal labels.
        return filter_var($host, \FILTER_VALIDATE_DOMAIN, \FILTER_FLAG_HOSTNAME) !== false
            && !str_ends_with($host, '.')
            && preg_match('/(?:^|\.)(?:[0-9]+|0x[0-9a-f]*)\z/', $host) === 0
            ? $host : null;
    }
}
