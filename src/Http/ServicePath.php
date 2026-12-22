<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

use InvalidArgumentException;

final readonly class ServicePath
{
    /** Reserved namespaces, independent of implemented protocol coverage. */
    public const array SUFFIXES = [
        'acme-challenge', 'appspecific', 'ashrae', 'brski', 'cmp', 'coap', 'coap-eap', 'cyclic-trigger',
        'dots', 'edhoc', 'est', 'genid', 'hoba', 'idp-proxy', 'looking-glass', 'masque', 'mercure',
        'ni', 'ohttp-gateway', 'pki-validation', 'rd', 'stun-key', 'thread',
    ];

    public string $template;

    /** @param array<int, string|PathParameter> $segments */
    public function __construct(public string $suffix, public array $segments = [])
    {
        if (!\in_array($suffix, self::SUFFIXES, true) || !array_is_list($segments)) {
            throw new InvalidArgumentException('Expected a service suffix and ordered segments.');
        }

        $template = '/.well-known/' . $suffix;
        $names = [];
        foreach ($segments as $segment) {
            if ($segment instanceof PathParameter) {
                if (isset($names[$segment->name])) {
                    throw new InvalidArgumentException('Duplicate service parameter.');
                }
                $names[$segment->name] = true;
                $segment = '{' . $segment->name . '}';
            } elseif ($suffix === IdpProxy::ID && \count($segments) === 1) {
                // RFC 8827 §7.5 distinguishes an explicit empty protocol from "default".
                if (preg_match('/\A[A-Za-z0-9._~-]{0,255}\z/', $segment) !== 1 || $segment === '.' || str_contains($segment, '..')) {
                    throw new InvalidArgumentException('Invalid IdP protocol.');
                }
            } elseif (!self::validLiteral($template, $segment)) {
                throw new InvalidArgumentException('Invalid literal service segment.');
            }
            $template .= '/' . $segment;
        }
        $this->template = $template;
    }

    /** @return array<string, string>|null */
    public function match(string $path): ?array
    {
        $parts = explode('/', $path, 4 + \count($this->segments));
        if (\count($parts) !== 3 + \count($this->segments) || \array_slice($parts, 0, 3) !== ['', '.well-known', $this->suffix]) {
            return null;
        }

        $parameters = [];
        foreach ($this->segments as $index => $segment) {
            $raw = $parts[$index + 3];
            if ($this->suffix === LookingGlass::ID) {
                $raw = strtolower($raw);
            }
            if ($segment instanceof PathParameter) {
                $value = $this->decode($segment, $raw);
                if ($value === null) {
                    return null;
                }
                $parameters[$segment->name] = $value;
            } elseif ($segment !== $raw) {
                return null;
            }
        }

        return $parameters;
    }

    private static function validLiteral(string $template, string $segment): bool
    {
        if ($segment === '') {
            return \in_array($template . '/', [Masque::UDP, Masque::IP], true);
        }
        return preg_match('/\A[A-Za-z0-9_-][A-Za-z0-9._-]*\z/', $segment) === 1 && !str_contains($segment, '..');
    }

    private function decode(PathParameter $segment, string $raw): ?string
    {
        return match ($this->suffix) {
            LookingGlass::ID => $segment->decodeNetworkValue($raw),
            Masque::ID => \in_array($this->template, [Masque::UDP, Masque::IP], true) ? $segment->decodeMasqueValue($raw) : $segment->decode($raw),
            default => $segment->decode($raw),
        };
    }
}
