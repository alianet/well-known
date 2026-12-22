<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Capability;

use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Http\Route;

final class ResourceCatalog
{
    // Classification, IANA suffix, specification version and URL, and authoring scope by concrete ID.
    private const array METADATA = [
        'agent-card.json' => [
            'registered', 'agent-card.json',
            'A2A v1.0.1 §§4.4, 8.2, 14.3',
            'https://a2a-protocol.org/v1.0.1/specification/',
            'extended',
        ],
        'api-catalog' => [
            'registered', 'api-catalog',
            'RFC 9727 §§2–4 and RFC 9264 §4.2',
            'https://www.rfc-editor.org/rfc/rfc9727.html',
            'basic',
        ],
        'apple-app-site-association' => [
            'vendor', null,
            'Apple Associated Domains living docs and TN3155',
            'https://developer.apple.com/documentation/technotes/tn3155-debugging-universal-links',
            'extended',
        ],
        'apple-developer-domain-association.txt' => [
            'historical-vendor', null,
            'Apple Sign in with Apple account help, living',
            'https://developer.apple.com/help/account/capabilities/configure-sign-in-with-apple-for-the-web',
            'none',
        ],
        'apple-developer-merchantid-domain-association' => [
            'vendor', null,
            'Apple Web Merchant Registration living docs',
            'https://developer.apple.com/documentation/applepaywebmerchantregistrationapi/preparing-merchant-domains-for-verification',
            'raw',
        ],
        'apple-developer-merchantid-domain-association.txt' => [
            'vendor', null,
            'Apple TN3103 living docs',
            'https://developer.apple.com/documentation/technotes/tn3103-apple-pay-on-the-web-troubleshooting-guide',
            'raw',
        ],
        'assetlinks.json' => [
            'registered', 'assetlinks.json',
            'Google DAL and Android App Links living docs',
            'https://developers.google.com/digital-asset-links/v1/statements',
            'extended',
        ],
        'atproto-did' => [
            'vendor', null,
            'AT Protocol Handle and DID living specs',
            'https://atproto.com/specs/handle#https-well-known-method',
            'basic',
        ],
        'caldav' => [
            'registered', 'caldav',
            'RFC 6764 §§3, 5–7',
            'https://www.rfc-editor.org/rfc/rfc6764.html',
            'basic',
        ],
        'carddav' => [
            'registered', 'carddav',
            'RFC 6764 §§4–7',
            'https://www.rfc-editor.org/rfc/rfc6764.html',
            'basic',
        ],
        'change-password' => [
            'registered', 'change-password',
            'W3C WD 2024-06-03 §2',
            'https://www.w3.org/TR/2024/WD-change-password-url/#semantics',
            'basic',
        ],
        'did.json' => [
            'registered', 'did.json',
            'did:web living method and DID Core 1.0',
            'https://w3c-ccg.github.io/did-method-web/#read-resolve',
            'extended',
        ],
        'funding-manifest-urls' => [
            'registered', 'funding-manifest-urls',
            'Funding Manifest v1.1.0 discovery',
            'https://fundingjson.org/#wellknown',
            'complete-scoped',
        ],
        'gpc.json' => [
            'registered', 'gpc.json',
            'W3C WD 2026-09-24',
            'https://www.w3.org/TR/2026/WD-gpc-20260924/',
            'complete-scoped',
        ],
        'jwks.json' => [
            'implementation-convention', null,
            'RFC 7517 §§4–5 and algorithm-specific JWA; path is local',
            'https://www.rfc-editor.org/rfc/rfc7517.html',
            'basic',
        ],
        'matrix/client' => [
            'registered-subpath', 'matrix',
            'Matrix v1.19 Client-Server discovery',
            'https://spec.matrix.org/v1.19/client-server-api/#getwell-knownmatrixclient',
            'basic',
        ],
        'matrix/server' => [
            'registered-subpath', 'matrix',
            'Matrix v1.19 Server-Server delegation',
            'https://spec.matrix.org/v1.19/server-server-api/#resolving-server-names',
            'complete-scoped',
        ],
        'microsoft-identity-association.json' => [
            'vendor', null,
            'Microsoft Entra publisher-domain living docs',
            'https://learn.microsoft.com/en-us/entra/identity-platform/howto-configure-publisher-domain#verify-a-new-domain-for-your-app',
            'complete-scoped',
        ],
        'mta-sts.txt' => [
            'registered', 'mta-sts.txt',
            'RFC 8461 §§3, 5',
            'https://www.rfc-editor.org/rfc/rfc8461.html',
            'complete-scoped',
        ],
        'nodeinfo' => [
            'registered', 'nodeinfo',
            'NodeInfo protocol 2.1 discovery',
            'https://nodeinfo.diaspora.software/protocol.html#discovery',
            'basic',
        ],
        'nostr.json' => [
            'registered', 'nostr.json',
            'NIP-05 living specification',
            'https://github.com/nostr-protocol/nips/blob/master/05.md',
            'extended',
        ],
        'oauth-authorization-server' => [
            'registered', 'oauth-authorization-server',
            'RFC 8414 §§2–3 and applicable registered metadata',
            'https://www.rfc-editor.org/rfc/rfc8414.html',
            'extended',
        ],
        'oauth-protected-resource' => [
            'registered', 'oauth-protected-resource',
            'RFC 9728 §§2–5',
            'https://www.rfc-editor.org/rfc/rfc9728.html',
            'extended',
        ],
        'openid-configuration' => [
            'registered', 'openid-configuration',
            'OIDC Discovery 1.0 errata set 2 §§3–4',
            'https://openid.net/specs/openid-connect-discovery-1_0.html',
            'extended',
        ],
        'security.txt' => [
            'registered', 'security.txt',
            'RFC 9116 §§2–3',
            'https://www.rfc-editor.org/rfc/rfc9116.html',
            'extended',
        ],
        'tdmrep.json' => [
            'registered', 'tdmrep.json',
            'TDMRep v3 Final CG Report 2024-05-10 §6.1',
            'https://www.w3.org/community/reports/tdmrep/CG-FINAL-tdmrep-20240510/#sec-tdm-file',
            'complete-scoped',
        ],
        'webauthn' => [
            'registered', 'webauthn',
            'WebAuthn L3 Rec 2026-08-25 §5.11; L4 draft tracked',
            'https://www.w3.org/TR/webauthn-3/#sctn-validating-related-origins',
            'complete-scoped',
        ],
        'webfinger' => [
            'registered', 'webfinger',
            'RFC 7033 §§4–5, 9',
            'https://www.rfc-editor.org/rfc/rfc7033.html',
            'basic',
        ],
    ];

    public static function get(string $id): ?ResourceCapability
    {
        $metadata = self::METADATA[$id] ?? null;
        if ($metadata === null) {
            return null;
        }

        [$classification, $registration, $version, $reference, $authoring] = $metadata;
        $standard = Standard::tryFrom($id);
        $route = Route::tryFrom($id);
        [$level, $kind] = match ($standard) {
            Standard::AppleMerchant, Standard::AppleMerchantTxt => ['L1', HandlingKind::Proof],
            null => $route === null ? ['L0', null] : ['L3', HandlingKind::Route],
            default => ['L2', HandlingKind::Document],
        };

        return new ResourceCapability(
            $id,
            $classification,
            $registration,
            $version,
            $reference,
            $level,
            $authoring,
            $standard,
            $route,
            $kind,
        );
    }

    /** @return list<ResourceCapability> Ordered by concrete ID. */
    public static function all(): array
    {
        return array_values(array_filter(array_map(self::get(...), array_keys(self::METADATA))));
    }

    /** @return list<ResourceCapability> Concrete paths for an exact IANA suffix. */
    public static function forRegistration(string $suffix): array
    {
        return array_values(array_filter(
            self::all(),
            static fn(ResourceCapability $resource): bool => $resource->registrationSuffix === $suffix,
        ));
    }

    /** @return list<Standard> In legacy configuration template order. */
    public static function staticDocuments(): array
    {
        return array_values(array_filter(
            Standard::cases(),
            static fn(Standard $standard): bool => self::get($standard->value)?->standard !== null,
        ));
    }
}
