<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

use Alianet\WellKnown\Document\Severity;
use Alianet\WellKnown\Document\ValidationIssue;
use Alianet\WellKnown\Document\ValidationProfile;
use InvalidArgumentException;

final class Masque
{
    public const string ID = 'masque';
    public const string REFERENCE = 'https://www.rfc-editor.org/rfc/rfc9484.html#section-12.3';
    public const string BASE = '/.well-known/masque';
    public const string UDP = self::BASE . '/udp/{target_host}/{target_port}/';
    public const string IP = self::BASE . '/ip/{target}/{ipproto}/';
    public const string NOTICE = 'MASQUE requires an external HTTP Datagram server for GET Upgrade or extended CONNECT. '
        . 'Use connect-udp at ' . self::UDP . ' or connect-ip at ' . self::IP;

    private const string HOST = '(?=[^/]{1,253}(?:/|%2[Ff]|$))(?:[A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+)*\.?|(?=[A-Fa-f0-9]*%3[Aa])(?![^/]*\.\.)(?:[A-Fa-f0-9.]|%3[Aa]){2,45})';
    private const string PORT = '(?:[1-9][0-9]{0,3}|[1-5][0-9]{4}|6[0-4][0-9]{3}|65[0-4][0-9]{2}|655[0-2][0-9]|6553[0-5])';
    private const string PROTOCOL = '(?:%2[Aa]|[0-9]{1,2}|1[0-9]{2}|2[0-4][0-9]|25[0-5])';

    /** @return list<ServicePath> */
    public static function paths(): array
    {
        return [
            new ServicePath(self::ID, ['udp', new PathParameter('target_host', self::HOST), new PathParameter('target_port', self::PORT), '']),
            new ServicePath(self::ID, ['ip', new PathParameter('target', self::target()), new PathParameter('ipproto', self::PROTOCOL), '']),
        ];
    }

    /**
     * Raw request routing only. The external server validates addresses, prefixes and access.
     *
     * @return array{string, string, string} Prefix, raw path pattern and HTTP Upgrade token.
     */
    public static function delegation(ServicePath $path): array
    {
        [$operation, $scope] = match ($path->template) {
            self::UDP => ['udp', self::HOST . '/' . self::PORT],
            self::IP => ['ip', self::target() . '/' . self::PROTOCOL],
            default => throw new InvalidArgumentException('Expected a MASQUE template.'),
        };
        $prefix = self::BASE . '/' . $operation . '/';

        return [$prefix, str_replace('.', '\\.', $prefix) . $scope . '/', 'connect-' . $operation];
    }

    public static function originIssue(Origin $origin, ValidationProfile $profile): ?ValidationIssue
    {
        return $origin->scheme === 'https' ? null : new ValidationIssue(
            'invalid_origin',
            $profile === ValidationProfile::Strict ? Severity::Error : Severity::Warning,
            '',
            'Strict MASQUE delegation requires HTTPS.',
            self::REFERENCE,
        );
    }

    private static function target(): string
    {
        return '(?:%2[Aa]|' . self::HOST . '(?:%2[Ff][0-9]{1,3})?)';
    }
}
