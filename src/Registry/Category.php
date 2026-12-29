<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Registry;

enum Category: string
{
    case Discovery = 'discovery';
    case Identity = 'identity';
    case Mail = 'mail';
    case Security = 'security';
    case Other = 'other';

    public static function forSuffix(string $suffix): self
    {
        return match ($suffix) {
            'agent-card.json', 'api-catalog', 'ashrae', 'csvm', 'host-meta', 'host-meta.json', 'ic-domains',
            'nodeinfo','open-resource-discovery', 'rd', 'terraform.json', 'webfinger' => self::Discovery,
            'assetlinks.json', 'did.json', 'did-configuration.json', 'gnap-as-rs', 'hoba', 'idp-proxy', 'jwt-vc-issuer',
            'nfv-oauth-server-configuration', 'oauth-authorization-server', 'oauth-protected-resource',
            'openid-configuration', 'openid-federation', 'private-token-issuer-directory', 'ssf-configuration',
            'uma2-configuration', 'webauthn' => self::Identity,
            'jmap', 'mta-sts.txt' => self::Mail,
            'acme-challenge', 'brski', 'cmp', 'coap-eap', 'csaf', 'csaf-aggregator', 'dots', 'edhoc', 'est',
            'http-opportunistic', 'mud', 'ohttp-gateway', 'pki-validation', 'privacy-sandbox-attestations.json',
            'related-website-set.json', 'sbom', 'security.txt', 'stun-key', 'tor-relay', 'tpcd' => self::Security,
            default => self::Other,
        };
    }
}
