<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

use Alianet\WellKnown\Document\Definitions;
use Alianet\WellKnown\Document\Standard;

enum Route: string
{
    case ChangePassword = 'change-password';
    case CalDav = 'caldav';
    case CardDav = 'carddav';
    case WebFinger = 'webfinger';
    case MatrixClient = 'matrix/client';
    case MatrixServer = 'matrix/server';

    case JwtVcIssuer = 'jwt-vc-issuer';
    case GnapAsRs = 'gnap-as-rs';
    case PrivateTokenIssuerDirectory = 'private-token-issuer-directory';
    case SsfConfiguration = 'ssf-configuration';
    case Uma2Configuration = 'uma2-configuration';
    case NfvOAuthServer = 'nfv-oauth-server-configuration';
    case OAuthServer = 'oauth-authorization-server';
    case OAuthResource = 'oauth-protected-resource';
    case OpenId = 'openid-configuration';
    case Jwks = 'jwks.json';
    case WebAuthn = 'webauthn';
    case AgentCard = 'agent-card.json';
    case ApiCatalog = 'api-catalog';
    case AssetLinks = 'assetlinks.json';
    case Gpc = 'gpc.json';
    case Security = 'security.txt';
    case MtaSts = 'mta-sts.txt';
    case Funding = 'funding-manifest-urls';
    case NodeInfo = 'nodeinfo';
    case OpenIdFederation = 'openid-federation';
    case DidConfiguration = 'did-configuration.json';
    case DidWeb = 'did.json';
    case Nostr = 'nostr.json';
    case Atproto = 'atproto-did';
    case AppleAssociation = 'apple-app-site-association';
    case AppleMerchant = 'apple-developer-merchantid-domain-association';
    case AppleMerchantTxt = 'apple-developer-merchantid-domain-association.txt';
    case TdmRep = 'tdmrep.json';
    case Microsoft = 'microsoft-identity-association.json';
    case HttpOpportunistic = 'http-opportunistic';
    case Mud = 'mud';
    case PrivacySandboxAttestations = 'privacy-sandbox-attestations.json';
    case RelatedWebsiteSet = 'related-website-set.json';
    case Tpcd = 'tpcd/grace-period.json';
    case DntPolicy = 'dnt-policy.txt';
    case Csvm = 'csvm';
    case IcDomains = 'ic-domains';
    case OpenResourceDiscovery = 'open-resource-discovery';
    case TrafficAdvice = 'traffic-advice';
    case Terraform = 'terraform.json';
    case TorRelayRsa = 'tor-relay/rsa-fingerprint.txt';
    case TorRelayEd25519 = 'tor-relay/ed25519-master-pubkey.txt';
    case ReputeTemplate = 'repute-template';
    case Probing = 'probing.txt';
    case Trust = 'trust.txt';

    public const string WEBFINGER_MEDIA_TYPE = 'application/jrd+json';

    public static function match(string $path): ?self
    {
        $prefix = '/.well-known/';

        return str_starts_with($path, $prefix) ? self::tryFrom(substr($path, \strlen($prefix))) : null;
    }

    /** @return non-empty-list<string> */
    public function methods(): array
    {
        $standard = Standard::tryFrom($this->value);
        if ($standard !== null && Definitions::get($standard)->preflightStatus !== null) {
            return ['GET', 'HEAD', 'OPTIONS'];
        }

        return match ($this) {
            self::CalDav, self::CardDav => ['GET', 'HEAD', 'OPTIONS', 'PROPFIND'],
            default => ['GET', 'HEAD'],
        };
    }

    public function isRedirect(): bool
    {
        return match ($this) {
            self::ChangePassword, self::CalDav, self::CardDav => true,
            default => false,
        };
    }
}
