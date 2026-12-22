<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

use InvalidArgumentException;

final readonly class PathParameter
{
    public function __construct(public string $name, private string $pattern)
    {
        if (preg_match('/\A[a-z][a-zA-Z0-9_]{0,30}\z/', $name) !== 1 || @preg_match($this->expression(), '') === false) {
            throw new InvalidArgumentException('Invalid service parameter definition.');
        }
    }

    public function decode(string $raw): ?string
    {
        if (\strlen($raw) > 765 || preg_match('/%(?![0-9A-Fa-f]{2})/', $raw) !== 0) {
            return null;
        }

        $value = rawurldecode($raw);
        if (
            preg_match('/\A[A-Za-z0-9._~-]{1,255}\z/', $value) !== 1
            || $value === '.' || str_contains($value, '..')
        ) {
            return null;
        }

        return preg_match($this->expression(), $value) === 1 ? $value : null;
    }

    /** @internal Looking Glass permits literal IPv6 addresses in individual path segments. */
    public function decodeNetworkValue(string $raw): ?string
    {
        if (str_contains($raw, '%')) {
            return null;
        }
        if (filter_var($raw, \FILTER_VALIDATE_IP, \FILTER_FLAG_IPV6) !== false) {
            return preg_match($this->expression(), $raw) === 1 ? $raw : null;
        }

        return $this->decode($raw);
    }

    /** @internal MASQUE scope uses encoded wildcards, IPv6 colons and prefix separators. */
    public function decodeMasqueValue(string $raw): ?string
    {
        if (\strlen($raw) > 259 || preg_match('/\A(?:[a-zA-Z0-9._-]|%2[AaFf]|%3[Aa])+\z/', $raw) !== 1) {
            return null;
        }

        return preg_match($this->expression(), $raw) === 1 ? rawurldecode($raw) : null;
    }

    private function expression(): string
    {
        return '~\A(?:' . $this->pattern . ')\z~D';
    }
}
