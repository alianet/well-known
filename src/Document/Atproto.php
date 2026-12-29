<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

use Alianet\WellKnown\Http\EndpointUri;
use Alianet\WellKnown\Http\Origin;

/** @internal */
final class Atproto
{
    private const array RESERVED_TLDS = [
        'alt',
        'arpa',
        'example',
        'internal',
        'invalid',
        'local',
        'localhost',
        'onion',
    ];

    public static function encode(Fields $fields): string
    {
        $fields->only('did');
        $did = $fields->string('did');
        if (self::validIdentifier($did)) {
            return $did;
        }

        $fields->fail('did', 'invalid_did', 'Expected a supported AT Protocol did:plc or hostname-level did:web.');
    }

    public static function validIdentifier(string $did): bool
    {
        if (preg_match('/\Adid:plc:[a-z2-7]{24}\z/', $did) === 1) {
            return true;
        }

        if (str_starts_with($did, 'did:web:')) {
            $host = substr($did, \strlen('did:web:'));
            if (
                self::identityHost($host)
                || (
                    preg_match('/\Alocalhost(?:%3[aA]([1-9][0-9]{0,4}))?\z/', $host, $parts) === 1
                    && (int) ($parts[1] ?? 443) <= 65535
                )
            ) {
                return true;
            }
        }

        return false;
    }

    public static function validatePublication(Fields $fields, ValidationProfile $profile): void
    {
        $did = self::encode($fields);
        if (
            $profile !== ValidationProfile::Strict
            || !str_starts_with($did, 'did:web:')
            || self::productionHost(substr($did, \strlen('did:web:')))
        ) {
            return;
        }

        $fields->fail('did', 'invalid_did', 'Local did:web identifiers require a development or testing profile.');
    }

    public static function productionOrigin(Origin $origin): bool
    {
        return $origin->scheme === 'https'
            && $origin->port === 443
            && self::productionHost($origin->host);
    }

    private static function productionHost(string $host): bool
    {
        return self::identityHost($host) && !str_ends_with($host, '.test');
    }

    private static function identityHost(string $host): bool
    {
        $labels = explode('.', $host);
        $tld = end($labels);

        return \count($labels) > 1
            && \strlen($host) <= 253
            && $host === strtolower($host)
            && EndpointUri::dnsHost($host)
            && !\in_array($tld, self::RESERVED_TLDS, true);
    }
}
