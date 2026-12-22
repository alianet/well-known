<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

use Alianet\WellKnown\Http\Origin;

/** @internal */
enum OriginRule
{
    case Any;
    case Http;
    case Https;
    case QualifiedDns;
    case DefaultPort;
    case Dns;
    case QualifiedDefaultPort;
    case PublicDns;
    case MtaSts;
    case Atproto;
    case DidWeb;

    public function accepts(Origin $origin): bool
    {
        $https = $origin->scheme === 'https';
        $defaultPort = $https && $origin->port === 443;

        return match ($this) {
            self::Any => true,
            self::Http => !$https,
            self::Https => $https,
            self::QualifiedDns => $https && $origin->isQualifiedDnsHost(),
            self::Atproto => Atproto::productionOrigin($origin),
            self::DidWeb => DidWeb::productionOrigin($origin),
            default => $defaultPort && $this->acceptsHost($origin),
        };
    }

    private function acceptsHost(Origin $origin): bool
    {
        return match ($this) {
            self::DefaultPort => true,
            self::Dns => $origin->isDnsHost(),
            self::QualifiedDefaultPort => $origin->isQualifiedDnsHost(),
            self::PublicDns => self::hasPublicStyleDnsHost($origin),
            self::MtaSts => str_starts_with($origin->host, 'mta-sts.')
                && substr_count($origin->host, '.') >= 2 && self::hasPublicStyleDnsHost($origin),
            default => false,
        };
    }

    private static function hasPublicStyleDnsHost(Origin $origin): bool
    {
        return $origin->isQualifiedDnsHost()
            && preg_match('/\.(?:alt|arpa|example|internal|invalid|local|localhost|onion|test)\z/', $origin->host) === 0;
    }
}
