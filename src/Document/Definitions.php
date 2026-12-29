<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

use Alianet\WellKnown\Capability\DocumentMetadata;
use Alianet\WellKnown\Capability\PathStrategy;
use Alianet\WellKnown\Capability\ResourceCatalog;
use Alianet\WellKnown\Http\Origin;
use Alianet\WellKnown\Registry\Registry;
use DateTimeImmutable;

/** @internal */
final class Definitions
{
    /**
     * @var array<string, StandardDefinition>
     */
    private static array $definitions = [];
    private static ?Registry $registry = null;

    public static function get(Standard $standard): StandardDefinition
    {
        if (self::$definitions === []) {
            self::$definitions = self::documents();
        }

        return self::$definitions[$standard->value];
    }

    public static function warnIfWithdrawn(Standard $standard, Fields $fields, ?Registry $registry = null): void
    {
        $resource = ResourceCatalog::get($standard->value);
        if ($resource?->registrationSuffix === null) {
            return;
        }

        $registry ??= self::$registry ??= Registry::default();
        if (!$resource->isWithdrawn($registry)) {
            return;
        }

        $fields->warn('', 'deprecated_registration', 'The IANA registration has been withdrawn.');
    }

    /** @return array<string, StandardDefinition> */
    private static function documents(): array
    {
        $discoveryLimit = new SizeLimit(262144, 'The discovery document exceeds 256 KiB.');

        return [
            Standard::Security->value => new StandardDefinition(
                'https://www.rfc-editor.org/rfc/rfc9116.html#section-2',
                new DocumentMetadata('RFC 9116 §§2–3', 'extended', reference: 'https://www.rfc-editor.org/rfc/rfc9116.html'),
                static fn(Fields $fields, ValidationProfile $profile, ?DateTimeImmutable $now): string
                    => SecurityTxt::encode($fields, $now ?? new DateTimeImmutable(), $profile),
                OriginRule::Https,
                'RFC 9116 requires HTTPS for security.txt discovery.',
                mediaType: 'text/plain; charset=utf-8',
                originReference: 'https://www.rfc-editor.org/rfc/rfc9116.html#section-3',
                binding: self::canonical(...),
            ),
            Standard::AssetLinks->value => new StandardDefinition(
                'https://developers.google.com/digital-asset-links/v1/statements',
                new DocumentMetadata('Google DAL and Android App Links living docs', 'extended'),
                AssetLinks::data(...),
                OriginRule::QualifiedDns,
                'Android App Links requires publication over HTTPS on the app link domain.',
            ),
            Standard::HttpOpportunistic->value => new StandardDefinition(
                'https://www.rfc-editor.org/rfc/rfc8164.html#section-2.3',
                new DocumentMetadata('RFC 8164 §2.3 (Historic)', 'complete-scoped'),
                HttpOpportunistic::origins(...),
                OriginRule::Http,
                'RFC 8164 defines discovery only for HTTP origins.',
                cacheControl: 'public, max-age=300',
                limit: $discoveryLimit,
                binding: HttpOpportunistic::bind(...),
            ),
            Standard::Mud->value => new StandardDefinition(
                'https://www.iana.org/assignments/well-known-uris/',
                new DocumentMetadata('IANA mud (obsoleted 2021-12-28)', 'raw'),
                static fn(Fields $fields): RenderedDocument => Mud::file($fields, $discoveryLimit),
                OriginRule::Https,
                'Strict MUD file publication requires HTTPS.',
                mediaType: Mud::TYPES[0],
                fileTypes: Mud::TYPES,
            ),
            Standard::PrivacySandboxAttestations->value => new StandardDefinition(
                'https://github.com/privacysandbox/attestation#validation-and-transparency-framework',
                new DocumentMetadata('Privacy Sandbox attestation (archived 2026-04-04)', 'raw'),
                static fn(Fields $fields): RenderedDocument => PrivacySandboxAttestations::file($fields, $discoveryLimit),
                OriginRule::Https,
                'Strict Privacy Sandbox attestation publication requires HTTPS.',
                fileTypes: PrivacySandboxAttestations::TYPES,
            ),
            Standard::Csvm->value => new StandardDefinition(
                'https://www.w3.org/TR/tabular-data-model/#default-locations-and-site-wide-location-configuration',
                new DocumentMetadata('W3C CSVW Model §5.3', 'extended'),
                Csvm::encode(...),
                OriginRule::Any,
                null,
                mediaType: 'text/plain; charset=utf-8',
                limit: $discoveryLimit,
            ),
            Standard::TorRelayRsa->value => new StandardDefinition(
                'https://spec.torproject.org/proposals/326-tor-relay-well-known-uri-rfc8615.html',
                new DocumentMetadata(
                    'Tor proposal 326, rsa-fingerprint.txt',
                    'complete-scoped',
                    classification: 'registered-subpath',
                    parentSuffix: 'tor-relay',
                ),
                TorRelay::fingerprints(...),
                OriginRule::Https,
                'Tor relay ownership proofs require HTTPS.',
                mediaType: 'text/plain; charset=utf-8',
                limit: new SizeLimit(1_000_000),
            ),
            Standard::TorRelayEd25519->value => new StandardDefinition(
                'https://spec.torproject.org/proposals/326-tor-relay-well-known-uri-rfc8615.html',
                new DocumentMetadata(
                    'Tor proposal 326, ed25519-master-pubkey.txt',
                    'complete-scoped',
                    classification: 'registered-subpath',
                    parentSuffix: 'tor-relay',
                ),
                TorRelay::publicKeys(...),
                OriginRule::Https,
                'Tor relay ownership proofs require HTTPS.',
                mediaType: 'text/plain; charset=utf-8',
                limit: new SizeLimit(1_000_000),
            ),
            Standard::OpenResourceDiscovery->value => new StandardDefinition(
                'https://github.com/open-resource-discovery/specification/blob/v1.18.0/docs/spec-v1/index.md#ord-configuration-endpoint',
                new DocumentMetadata('Open Resource Discovery 1.18.0', 'extended'),
                OpenResourceDiscovery::encode(...),
                OriginRule::Any,
                null,
                'application/json; charset=utf-8',
                limit: $discoveryLimit,
                privateKeyMessage: 'ORD configuration must exclude private keys.',
            ),
            Standard::TrafficAdvice->value => new StandardDefinition(
                'https://buettner.github.io/private-prefetch-proxy/traffic-advice.html',
                new DocumentMetadata('Traffic Advice draft, 12 May 2022', 'extended'),
                TrafficAdvice::encode(...),
                OriginRule::Trustworthy,
                'Traffic advice requires a potentially trustworthy origin.',
                'application/trafficadvice+json',
                cacheControl: 'public, max-age=1800',
                limit: $discoveryLimit,
                privateKeyMessage: 'Traffic advice must exclude private keys.',
            ),
            Standard::Terraform->value => new StandardDefinition(
                'https://developer.hashicorp.com/terraform/internals/remote-service-discovery',
                new DocumentMetadata('Terraform v1.17.x Remote Service Discovery and Login', 'extended'),
                Terraform::encode(...),
                OriginRule::QualifiedDns,
                'Terraform discovery requires HTTPS on a qualified DNS host.',
                limit: $discoveryLimit,
                privateKeyMessage: 'Terraform discovery must exclude private keys.',
            ),
            Standard::IcDomains->value => new StandardDefinition(
                'https://docs.internetcomputer.org/guides/frontends/custom-domains/',
                new DocumentMetadata('ICP Custom domains, steps 2–3', 'extended'),
                IcDomains::encode(...),
                OriginRule::Any,
                null,
                mediaType: 'text/plain; charset=utf-8',
                limit: $discoveryLimit,
            ),
            Standard::ReputeTemplate->value => new StandardDefinition(
                'https://www.rfc-editor.org/rfc/rfc7072.html#section-3.2',
                new DocumentMetadata('RFC 7072 §§3.2–3.3', 'extended'),
                ReputeTemplate::encode(...),
                OriginRule::Any,
                null,
                mediaType: 'text/plain; charset=utf-8',
                cacheControl: 'public, max-age=86400',
                limit: $discoveryLimit,
            ),
            Standard::Probing->value => new StandardDefinition(
                'https://www.rfc-editor.org/rfc/rfc9511.html#section-2.2',
                new DocumentMetadata('RFC 9511 §2.2', 'extended'),
                ProbingTxt::encode(...),
                OriginRule::Https,
                'Strict probe description publication requires HTTPS.',
                mediaType: 'text/plain; charset=utf-8',
                limit: $discoveryLimit,
                privateKeyMessage: 'Private keys are forbidden in probe descriptions.',
                binding: self::canonical(...),
            ),
            Standard::Trust->value => new StandardDefinition(
                'https://journallist.net/reference-document-for-trust-txt-specifications',
                new DocumentMetadata('JournalList trust.txt 1.5', 'extended'),
                TrustTxt::encode(...),
                OriginRule::Any,
                null,
                mediaType: 'text/plain; charset=utf-8',
                limit: $discoveryLimit,
                privateKeyMessage: 'Private keys are forbidden in publisher declarations.',
                binding: TrustTxt::bind(...),
            ),
            Standard::DntPolicy->value => new StandardDefinition(
                'https://www.eff.org/dnt-policy',
                new DocumentMetadata('EFF DNT Policy 1.0 and listed drafts', 'raw'),
                Discovery::dntPolicy(...),
                OriginRule::Https,
                'EFF requires HTTPS for dnt-policy.txt.',
                mediaType: 'text/plain',
                proof: true,
            ),
            Standard::Tpcd->value => new StandardDefinition(
                'https://github.com/explainers-by-googlers/3pcd-grace-period-opt-out/blob/main/well-known-specification.md',
                new DocumentMetadata(
                    'TPCD grace period (2026-01-22)',
                    'raw',
                    classification: 'registered-subpath',
                    parentSuffix: 'tpcd',
                ),
                static fn(Fields $fields): RenderedDocument => Tpcd::file($fields, $discoveryLimit),
                OriginRule::Https,
                'Strict TPCD publication requires HTTPS.',
                fileTypes: Tpcd::TYPES,
            ),
            Standard::RelatedWebsiteSet->value => new StandardDefinition(
                'https://github.com/GoogleChrome/related-website-sets/blob/main/Well-Known-Specification.md',
                new DocumentMetadata('Related Website Sets (archived 2025-11-24)', 'raw'),
                static fn(Fields $fields, ValidationProfile $profile): RenderedDocument
                    => RelatedWebsiteSet::file($fields, $profile, $discoveryLimit),
                OriginRule::Https,
                'Related Website Sets require HTTPS.',
                binding: static function (Fields $fields, PublicationContext $context) use ($discoveryLimit): void {
                    RelatedWebsiteSet::bind($fields, $context, $discoveryLimit);
                },
            ),
            Standard::Gpc->value => new StandardDefinition(
                'https://www.w3.org/TR/2026/WD-gpc-20260924/#gpc-support-representation',
                new DocumentMetadata(
                    'W3C WD 2026-09-24',
                    'complete-scoped',
                    reference: 'https://www.w3.org/TR/2026/WD-gpc-20260924/',
                ),
                self::gpc(...),
                OriginRule::Https,
                'The strict gpc.json publication policy requires HTTPS at the discovery origin.',
            ),
            Standard::MtaSts->value => new StandardDefinition(
                'https://www.rfc-editor.org/rfc/rfc8461.html#section-3.2',
                new DocumentMetadata(
                    'RFC 8461 §§3, 5',
                    'complete-scoped',
                    reference: 'https://www.rfc-editor.org/rfc/rfc8461.html',
                ),
                MtaSts::encode(...),
                OriginRule::MtaSts,
                'Strict MTA-STS publication requires HTTPS on port 443 at mta-sts.<public-style DNS domain>.',
                mediaType: 'text/plain; charset=us-ascii',
            ),
            Standard::AppleAssociation->value => new StandardDefinition(
                'https://developer.apple.com/documentation/xcode/supporting-associated-domains',
                new DocumentMetadata(
                    'Apple Associated Domains living docs and TN3155',
                    'extended',
                    reference: 'https://developer.apple.com/documentation/technotes/tn3155-debugging-universal-links',
                    classification: 'vendor',
                ),
                AppleAssociation::data(...),
                OriginRule::QualifiedDefaultPort,
                'The strict Apple publication policy requires HTTPS on port 443 at a qualified DNS name.',
                limit: new SizeLimit(131072, 'The association file exceeds 128 KiB.'),
            ),
            Standard::JwtVcIssuer->value => new StandardDefinition(
                'https://datatracker.ietf.org/doc/html/draft-ietf-oauth-sd-jwt-vc-28#section-4',
                new DocumentMetadata('draft-ietf-oauth-sd-jwt-vc-28 §§3–4', 'extended'),
                JwtVcIssuer::data(...),
                OriginRule::Https,
                'SD-JWT VC requires HTTPS at the issuer origin.',
                pathStrategy: PathStrategy::WellKnownBeforeIdentifierPath,
                cacheControl: 'public, max-age=300',
                limit: $discoveryLimit,
                privateKeyMessage: 'Issuer metadata must exclude private keys.',
            ),
            Standard::GnapAsRs->value => new StandardDefinition(
                'https://www.rfc-editor.org/rfc/rfc9767.html#section-3.1',
                new DocumentMetadata('RFC 9767 §3.1', 'complete-scoped'),
                GnapAsRs::data(...),
                OriginRule::Https,
                'GNAP discovery requires HTTPS.',
                limit: $discoveryLimit,
                privateKeyMessage: 'GNAP discovery must exclude private keys.',
                binding: GnapAsRs::bind(...),
            ),
            Standard::PrivateTokenIssuerDirectory->value => new StandardDefinition(
                'https://www.rfc-editor.org/rfc/rfc9578.html#section-4',
                new DocumentMetadata('RFC 9578 §4', 'complete-scoped'),
                PrivateTokenIssuerDirectory::data(...),
                OriginRule::Https,
                'Strict Privacy Pass directory publication requires HTTPS.',
                mediaType: 'application/private-token-issuer-directory',
                cacheControl: 'public, max-age=300',
                limit: $discoveryLimit,
                privateKeyMessage: 'The issuer directory must exclude private keys.',
            ),
            Standard::SsfConfiguration->value => new StandardDefinition(
                'https://openid.net/specs/openid-sharedsignals-framework-1_0.html#section-7',
                new DocumentMetadata('OpenID Shared Signals Framework 1.0 §7', 'extended'),
                SsfConfiguration::data(...),
                OriginRule::Https,
                'SSF requires HTTPS at the issuer origin.',
                pathStrategy: PathStrategy::WellKnownBeforeIdentifierPath,
                limit: $discoveryLimit,
                privateKeyMessage: 'Transmitter metadata must exclude private keys.',
            ),
            Standard::Uma2Configuration->value => new StandardDefinition(
                'https://docs.kantarainitiative.org/uma/wg/rec-oauth-uma-grant-2.0.html#as-config',
                new DocumentMetadata('UMA 2.0 Grant §2 and RFC 8414 §2', 'extended'),
                static fn(Fields $fields, ValidationProfile $profile): array
                    => OAuthMetadata::data(Standard::Uma2Configuration, $fields, $profile),
                OriginRule::Https,
                'UMA discovery requires HTTPS at the issuer origin.',
                pathStrategy: PathStrategy::WellKnownAfterIdentifierPath,
                cors: true,
                limit: $discoveryLimit,
            ),
            Standard::NfvOAuthServer->value => new StandardDefinition(
                'https://www.etsi.org/deliver/etsi_gs/NFV-SEC/001_099/022/02.07.01_60/gs_NFV-SEC022v020701p.pdf',
                new DocumentMetadata('ETSI GS NFV-SEC 022 V2.7.1 §5.1.4', 'extended'),
                NfvOAuthMetadata::data(...),
                OriginRule::Https,
                'NFV discovery requires HTTPS at the issuer origin.',
                pathStrategy: PathStrategy::WellKnownBeforeIdentifierPath,
                cors: true,
                limit: $discoveryLimit,
                privateKeyMessage: 'NFV metadata must contain only public information.',
            ),
            Standard::OAuthServer->value => new StandardDefinition(
                'https://www.rfc-editor.org/rfc/rfc8414.html',
                new DocumentMetadata('RFC 8414 §§2–3 and applicable registered metadata', 'extended'),
                static fn(Fields $fields, ValidationProfile $profile): array
                    => OAuthMetadata::data(Standard::OAuthServer, $fields, $profile),
                OriginRule::Https,
                'RFC 8414 requires HTTPS at the issuer origin.',
                pathStrategy: PathStrategy::WellKnownBeforeIdentifierPath,
                cors: true,
                limit: $discoveryLimit,
            ),
            Standard::OAuthResource->value => new StandardDefinition(
                'https://www.rfc-editor.org/rfc/rfc9728.html',
                new DocumentMetadata('RFC 9728 §§2–5', 'extended'),
                static fn(Fields $fields, ValidationProfile $profile): array
                    => OAuthMetadata::data(Standard::OAuthResource, $fields, $profile),
                OriginRule::Https,
                'RFC 9728 requires HTTPS at the protected resource origin.',
                pathStrategy: PathStrategy::WellKnownBeforeIdentifierPath,
                identifier: 'resource',
                cors: true,
                limit: $discoveryLimit,
            ),
            Standard::OpenId->value => new StandardDefinition(
                'https://openid.net/specs/openid-connect-discovery-1_0.html',
                new DocumentMetadata('OIDC Discovery 1.0 errata set 2 §§3–4', 'extended'),
                static fn(Fields $fields, ValidationProfile $profile): array
                    => OAuthMetadata::data(Standard::OpenId, $fields, $profile),
                OriginRule::Https,
                'OpenID Connect Discovery requires HTTPS at the issuer origin.',
                pathStrategy: PathStrategy::WellKnownAfterIdentifierPath,
                cors: true,
                limit: $discoveryLimit,
            ),
            Standard::Jwks->value => new StandardDefinition(
                'https://www.rfc-editor.org/rfc/rfc7517.html',
                new DocumentMetadata(
                    'RFC 7517 §§4–5 and algorithm-specific JWA; path is local',
                    'basic',
                    classification: 'implementation-convention',
                ),
                PublicKeys::data(...),
                OriginRule::Https,
                'The library requires HTTPS for this endpoint in the strict profile.',
                mediaType: 'application/jwk-set+json',
                cors: true,
                limit: $discoveryLimit,
            ),
            Standard::WebAuthn->value => new StandardDefinition(
                'https://www.w3.org/TR/webauthn-3/#sctn-validating-related-origins',
                new DocumentMetadata('WebAuthn L3 Rec 2026-08-25 §5.11; L4 draft tracked', 'complete-scoped'),
                Discovery::webAuthn(...),
                OriginRule::PublicDns,
                'Strict WebAuthn publication requires HTTPS on port 443 at a public-style DNS name for the RP ID.',
                limit: $discoveryLimit,
            ),
            Standard::AgentCard->value => new StandardDefinition(
                'https://a2a-protocol.org/latest/specification/',
                new DocumentMetadata(
                    'A2A v1.0.1 §§4.4, 8.2, 14.3',
                    'extended',
                    reference: 'https://a2a-protocol.org/v1.0.1/specification/',
                ),
                AgentCard::data(...),
                OriginRule::Https,
                'A2A recommends HTTPS for well-known discovery. Strict publication requires it.',
                limit: $discoveryLimit,
                privateKeyMessage: 'Agent Cards must exclude private key material.',
            ),
            Standard::ApiCatalog->value => new StandardDefinition(
                'https://www.rfc-editor.org/rfc/rfc9727.html',
                new DocumentMetadata('RFC 9727 §§2–4 and RFC 9264 §4.2', 'basic'),
                Discovery::links(...),
                OriginRule::Https,
                'This protocol requires HTTPS for well-known discovery.',
                mediaType: 'application/linkset+json; profile="https://www.rfc-editor.org/info/rfc9727"',
                binding: self::anchor(...),
                catalogLink: true,
                limit: $discoveryLimit,
            ),
            Standard::Funding->value => new StandardDefinition(
                'https://fundingjson.org/',
                new DocumentMetadata(
                    'Funding Manifest v1.1.0 discovery',
                    'complete-scoped',
                    reference: 'https://fundingjson.org/#wellknown',
                ),
                Discovery::funding(...),
                OriginRule::Https,
                'The strict funding-manifest-urls publication policy requires HTTPS at the discovery origin.',
                mediaType: 'text/plain',
            ),
            Standard::NodeInfo->value => new StandardDefinition(
                'https://nodeinfo.diaspora.software/protocol.html',
                new DocumentMetadata(
                    'NodeInfo protocol 2.1 discovery',
                    'basic',
                    reference: 'https://nodeinfo.diaspora.software/protocol.html#discovery',
                ),
                Discovery::nodeInfo(...),
                OriginRule::Https,
                'The strict NodeInfo publication policy requires HTTPS at the discovery origin.',
                limit: $discoveryLimit,
            ),
            Standard::OpenIdFederation->value => new StandardDefinition(
                'https://openid.net/specs/openid-federation-1_0.html#section-9',
                new DocumentMetadata('OpenID Federation 1.0 Final', 'raw'),
                OpenIdFederation::encode(...),
                OriginRule::Https,
                'OpenID Federation requires HTTPS.',
                mediaType: 'application/entity-statement+jwt',
                pathStrategy: PathStrategy::WellKnownAfterIdentifierPath,
                identifier: 'content',
                proof: true,
                identifierResolver: OpenIdFederation::identifier(...),
            ),
            Standard::DidConfiguration->value => new StandardDefinition(
                'https://identity.foundation/well-known-did-configuration/resources/did-configuration/',
                new DocumentMetadata('DIF Well Known DID Configuration 1.0.0', 'extended'),
                DidConfiguration::data(...),
                OriginRule::Https,
                'DIF DID Configuration requires HTTPS.',
                binding: DidConfiguration::bind(...),
                limit: $discoveryLimit,
                privateKeyMessage: 'Private keys cannot be published.',
            ),
            Standard::DidWeb->value => new StandardDefinition(
                'https://w3c-ccg.github.io/did-method-web/',
                new DocumentMetadata(
                    'did:web living method and DID Core 1.0',
                    'extended',
                    reference: 'https://w3c-ccg.github.io/did-method-web/#read-resolve',
                ),
                DidWeb::data(...),
                OriginRule::DidWeb,
                'Production did:web discovery requires HTTPS at a fully qualified public DNS name.',
                binding: static function (Fields $fields, PublicationContext $context): void {
                    DidWeb::validatePublication($fields, Origin::fromString($context->origin));
                },
                cors: true,
            ),
            Standard::Nostr->value => new StandardDefinition(
                'https://github.com/nostr-protocol/nips/blob/master/05.md',
                new DocumentMetadata('NIP-05 living specification', 'extended'),
                Nostr::data(...),
                OriginRule::PublicDns,
                'Strict NIP-05 publication requires HTTPS on port 443 at a public-style DNS name.',
                cors: true,
            ),
            Standard::Atproto->value => new StandardDefinition(
                'https://atproto.com/specs/handle#https-well-known-method',
                new DocumentMetadata('AT Protocol Handle and DID living specs', 'basic', classification: 'vendor'),
                Atproto::encode(...),
                OriginRule::Atproto,
                'AT Protocol requires HTTPS on port 443 at a production handle domain.',
                binding: static function (Fields $fields, PublicationContext $context): void {
                    Atproto::validatePublication($fields, $context->profile);
                },
                mediaType: 'text/plain',
            ),
            Standard::AppleMerchant->value => new StandardDefinition(
                'https://developer.apple.com/documentation/applepaywebmerchantregistrationapi/preparing-merchant-domains-for-verification',
                new DocumentMetadata('Apple Web Merchant Registration living docs', 'raw', classification: 'vendor'),
                Discovery::appleProof(...),
                OriginRule::QualifiedDefaultPort,
                'The strict Apple publication policy requires HTTPS on port 443 at a qualified DNS name.',
                mediaType: 'text/plain',
                proof: true,
            ),
            Standard::AppleMerchantTxt->value => new StandardDefinition(
                'https://developer.apple.com/documentation/technotes/tn3103-apple-pay-on-the-web-troubleshooting-guide',
                new DocumentMetadata('Apple TN3103 living docs', 'raw', classification: 'vendor'),
                Discovery::appleProof(...),
                OriginRule::QualifiedDefaultPort,
                'The strict Apple publication policy requires HTTPS on port 443 at a qualified DNS name.',
                mediaType: 'text/plain',
                proof: true,
            ),
            Standard::MatrixClient->value => new StandardDefinition(
                'https://spec.matrix.org/v1.19/client-server-api/#getwell-knownmatrixclient',
                new DocumentMetadata(
                    'Matrix v1.19 Client-Server discovery',
                    'basic',
                    classification: 'registered-subpath',
                    parentSuffix: 'matrix',
                ),
                MatrixClient::encode(...),
                OriginRule::DefaultPort,
                'Matrix client discovery uses HTTPS on port 443.',
                cors: true,
                cacheControl: 'public, max-age=300',
                preflightStatus: 204,
            ),
            Standard::MatrixServer->value => new StandardDefinition(
                'https://spec.matrix.org/v1.19/server-server-api/#resolving-server-names',
                new DocumentMetadata(
                    'Matrix v1.19 Server-Server delegation',
                    'complete-scoped',
                    classification: 'registered-subpath',
                    parentSuffix: 'matrix',
                ),
                MatrixServer::encode(...),
                OriginRule::Dns,
                'Matrix federation discovers well-known delegation at a DNS name over HTTPS on port 443.',
                cacheControl: 'public, max-age=86400',
            ),
            Standard::TdmRep->value => new StandardDefinition(
                'https://www.w3.org/community/reports/tdmrep/CG-FINAL-tdmrep-20240510/#sec-tdm-file',
                new DocumentMetadata('TDMRep v3 Final CG Report 2024-05-10 §6.1', 'complete-scoped'),
                TdmRep::data(...),
                OriginRule::Any,
                null,
                limit: $discoveryLimit,
            ),
            Standard::Microsoft->value => new StandardDefinition(
                'https://learn.microsoft.com/en-us/entra/identity-platform/howto-configure-publisher-domain',
                new DocumentMetadata(
                    'Microsoft Entra publisher-domain living docs',
                    'complete-scoped',
                    reference: 'https://learn.microsoft.com/en-us/entra/identity-platform/howto-configure-publisher-domain#verify-a-new-domain-for-your-app',
                    classification: 'vendor',
                ),
                Discovery::microsoft(...),
                OriginRule::PublicDns,
                'The strict Microsoft Entra publication policy requires HTTPS on port 443 at a public-style DNS name.',
                limit: $discoveryLimit,
            ),
        ];
    }

    /** @return array{gpc: bool, lastUpdate: string} */
    private static function gpc(Fields $fields): array
    {
        $fields->only('gpc', 'lastUpdate');
        $gpc = $fields->bool('gpc');
        $fields->date('lastUpdate', allowDateOnly: true);

        return ['gpc' => $gpc, 'lastUpdate' => $fields->string('lastUpdate')];
    }

    private static function canonical(Fields $fields, PublicationContext $context): void
    {
        $standard = Standard::from($context->document->endpoint);
        $canonical = $context->document->fields['canonical'] ?? null;
        if (
            $canonical === null
            || (\is_array($canonical) && \in_array($context->origin . $standard->path(), $canonical, true))
        ) {
            return;
        }

        $fields->fail(
            'canonical',
            'origin_mismatch',
            "The {$standard->value} Canonical field must include its public URI.",
        );
    }

    private static function anchor(Fields $fields, PublicationContext $context): void
    {
        $anchor = Discovery::catalogAnchor($fields, $context->profile);
        $anchorOrigin = Origin::fromString(substr($anchor, 0, -\strlen(Standard::ApiCatalog->path())));
        if ($anchorOrigin->key() === Origin::fromString($context->origin)->key()) {
            return;
        }

        $fields->fail('anchor', 'origin_mismatch', 'The catalog anchor must match its publication URL.');
    }
}
