<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

use Alianet\WellKnown\Http\EndpointUri;

/** @internal */
final class IcDomains
{
    public static function encode(Fields $fields): string
    {
        $fields->only('domains');
        $domains = [];
        foreach ($fields->strings('domains') as $index => $domain) {
            if (!str_contains($domain, '.') || !EndpointUri::dnsHost($domain)) {
                $fields->fail("domains.$index", 'invalid_domain', 'Expected a multi-label ASCII DNS hostname.');
            }

            $host = strtolower($domain);
            if (isset($domains[$host])) {
                $fields->fail("domains.$index", 'duplicate_domain', 'Each domain must occur only once.');
            }

            $domains[$host] = $host;
        }

        return implode("\n", $domains) . "\n";
    }
}
