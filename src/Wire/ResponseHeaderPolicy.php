<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Wire;

use Alianet\WellKnown\Document\Standard;

/** Offline expectations for a successful document GET, independent of publication defaults. */
final readonly class ResponseHeaderPolicy
{
    private const string TYPE = 'Content-Type';
    private const string ORIGIN = 'Access-Control-Allow-Origin';
    private const string HTTP = 'RFC 9110 §8.3 / Wire profile v1';
    private const string MATRIX = 'Matrix 1.19 Client-Server, Server discovery and CORS';
    private const string CATALOG = 'RFC 9727 §4.2 / RFC 9264 §5';
    private const string ORD = 'ORD 1.18.0, ORD Configuration Endpoint';

    /**
     * @var non-empty-list<HeaderRule>
     */
    public array $rules;

    private function __construct(public HeaderRule $contentType, HeaderRule ...$additional)
    {
        $this->rules = [$contentType, ...array_values($additional)];
    }

    public static function forStandard(Standard $standard): self
    {
        /** @var array<string, self> $policies */
        static $policies = self::policies();

        return $policies[$standard->value];
    }

    /** Null identifies an unassessed field, distinct from an explicitly optional one. */
    public function rule(string $name, ?string $parameter = null): ?HeaderRule
    {
        $key = $parameter === null ? null : strtolower($parameter);
        foreach ($this->rules as $rule) {
            if ($key === $rule->parameter && strcasecmp($name, $rule->name) === 0) {
                return $rule;
            }
        }

        return null;
    }

    /** @return array<string, self> */
    private static function policies(): array
    {
        $json = new HeaderRule(self::TYPE, HeaderRequirement::Recommended, self::HTTP, ['application/json']);
        $text = new HeaderRule(self::TYPE, HeaderRequirement::Recommended, self::HTTP, ['text/plain']);
        $opaque = new self(new HeaderRule(self::TYPE, HeaderRequirement::Optional, 'Wire profile v1, opaque files'));
        $relay = new self(new HeaderRule(self::TYPE, HeaderRequirement::Required, 'Tor proposal 326, relay files', ['text/plain']));

        return [
            Standard::Security->value => new self(
                new HeaderRule(self::TYPE, HeaderRequirement::Required, 'RFC 9116 §§3–4', ['text/plain']),
                new HeaderRule(self::TYPE, HeaderRequirement::Required, 'RFC 9116 §3', ['utf-8'], 'charset'),
            ),
            Standard::Probing->value => new self(
                new HeaderRule(self::TYPE, HeaderRequirement::Required, 'RFC 9511 §2.2 / RFC 9116 §4', ['text/plain']),
                new HeaderRule(self::TYPE, HeaderRequirement::Optional, 'RFC 9511 §2.2 / RFC 9116 §4', ['utf-8'], 'charset'),
            ),
            Standard::ReputeTemplate->value => new self(
                new HeaderRule(self::TYPE, HeaderRequirement::Required, 'RFC 7072 §3.2', ['text/plain']),
                new HeaderRule('Expires', HeaderRequirement::Recommended, 'RFC 7072 §3.2'),
            ),
            Standard::TorRelayRsa->value => $relay,
            Standard::TorRelayEd25519->value => $relay,
            Standard::MtaSts->value => new self(
                new HeaderRule(self::TYPE, HeaderRequirement::Recommended, 'RFC 8461 §3.2', ['text/plain']),
                new HeaderRule(self::TYPE, HeaderRequirement::Optional, 'RFC 8461 §3.2', ['utf-8', 'us-ascii'], 'charset'),
            ),
            Standard::Atproto->value => new self(
                new HeaderRule(self::TYPE, HeaderRequirement::Recommended, 'AT Protocol Handle, HTTPS Well-Known Method', ['text/plain']),
            ),
            Standard::Trust->value => new self($text),
            Standard::Csvm->value => new self($text),
            Standard::Funding->value => new self($text),
            Standard::IcDomains->value => new self($text),
            Standard::OpenIdFederation->value => new self(
                new HeaderRule(self::TYPE, HeaderRequirement::Required, 'OpenID Federation 1.0 §9.2', ['application/entity-statement+jwt']),
            ),
            Standard::AppleMerchant->value => $opaque,
            Standard::AppleMerchantTxt->value => $opaque,
            Standard::DntPolicy->value => $opaque,
            Standard::AssetLinks->value => new self(
                new HeaderRule(self::TYPE, HeaderRequirement::Required, 'Digital Asset Links v1, Creating a Statement List', ['application/json']),
            ),
            Standard::Gpc->value => new self(
                new HeaderRule(self::TYPE, HeaderRequirement::Required, 'GPC WD 2026-09-24 §4.1', ['application/json']),
            ),
            Standard::JwtVcIssuer->value => new self(
                new HeaderRule(self::TYPE, HeaderRequirement::Required, 'draft-ietf-oauth-sd-jwt-vc-28 §4.2', ['application/json']),
            ),
            Standard::GnapAsRs->value => new self($json),
            Standard::PrivateTokenIssuerDirectory->value => new self(
                new HeaderRule(self::TYPE, HeaderRequirement::Required, 'RFC 9578 §4', ['application/private-token-issuer-directory']),
            ),
            Standard::SsfConfiguration->value => new self(
                new HeaderRule(self::TYPE, HeaderRequirement::Required, 'OpenID SSF 1.0 §7.2', ['application/json']),
            ),
            Standard::Uma2Configuration->value => new self(
                new HeaderRule(self::TYPE, HeaderRequirement::Required, 'UMA 2.0 Grant §2 / RFC 8414 §3.2', ['application/json']),
            ),
            Standard::NfvOAuthServer->value => new self(
                new HeaderRule(self::TYPE, HeaderRequirement::Required, 'ETSI GS NFV-SEC 022 V2.7.1 §5.1.4', ['application/json']),
            ),
            Standard::OAuthServer->value => new self(
                new HeaderRule(self::TYPE, HeaderRequirement::Required, 'RFC 8414 §3.2', ['application/json']),
            ),
            Standard::OAuthResource->value => new self(
                new HeaderRule(self::TYPE, HeaderRequirement::Required, 'RFC 9728 §3.2', ['application/json']),
            ),
            Standard::OpenId->value => new self(
                new HeaderRule(self::TYPE, HeaderRequirement::Required, 'OpenID Connect Discovery 1.0 §4', ['application/json']),
                new HeaderRule(self::ORIGIN, HeaderRequirement::Recommended, 'OpenID Connect Discovery 1.0 §4'),
            ),
            Standard::WebAuthn->value => new self(
                new HeaderRule(self::TYPE, HeaderRequirement::Required, 'WebAuthn Level 3, Validating Related Origins', ['application/json']),
            ),
            Standard::MatrixClient->value => new self(
                new HeaderRule(self::TYPE, HeaderRequirement::Required, 'Matrix 1.19 Client-Server, API standards', ['application/json']),
                new HeaderRule(self::ORIGIN, HeaderRequirement::Recommended, self::MATRIX, ['*'], comparison: HeaderValueComparison::SingleExact),
                new HeaderRule('Access-Control-Allow-Methods', HeaderRequirement::Recommended, self::MATRIX, ['GET'], comparison: HeaderValueComparison::AllExact),
                new HeaderRule('Access-Control-Allow-Headers', HeaderRequirement::Recommended, self::MATRIX, ['X-Requested-With', 'Content-Type', 'Authorization'], comparison: HeaderValueComparison::AllAsciiInsensitive),
            ),
            Standard::MatrixServer->value => new self(
                new HeaderRule(self::TYPE, HeaderRequirement::Recommended, 'Matrix 1.19 Server-Server, GET /.well-known/matrix/server', ['application/json']),
            ),
            Standard::HttpOpportunistic->value => new self(
                new HeaderRule(self::TYPE, HeaderRequirement::Required, 'RFC 8164 §2.3', ['application/json']),
            ),
            Standard::Terraform->value => new self(
                new HeaderRule(self::TYPE, HeaderRequirement::Required, 'Terraform Remote Service Discovery, Discovery Process', ['application/json']),
            ),
            Standard::OpenResourceDiscovery->value => new self(
                new HeaderRule(self::TYPE, HeaderRequirement::Required, self::ORD, ['application/json']),
                new HeaderRule(self::TYPE, HeaderRequirement::Required, self::ORD, ['utf-8'], 'charset'),
            ),
            Standard::ApiCatalog->value => new self(
                new HeaderRule(self::TYPE, HeaderRequirement::Required, self::CATALOG, ['application/linkset+json']),
                new HeaderRule(self::TYPE, HeaderRequirement::Recommended, self::CATALOG, ['https://www.rfc-editor.org/info/rfc9727'], 'profile', HeaderValueComparison::AllExact),
                new HeaderRule('Link', HeaderRequirement::Optional, 'RFC 9727 §§2–3'),
            ),
            Standard::TrafficAdvice->value => new self(
                new HeaderRule(self::TYPE, HeaderRequirement::Required, 'Traffic Advice §5', ['application/trafficadvice+json']),
            ),
            Standard::Jwks->value => new self(
                new HeaderRule(self::TYPE, HeaderRequirement::Recommended, 'RFC 9110 §8.3 / RFC 7517 §8.5', ['application/jwk-set+json', 'application/json']),
            ),
            Standard::DidConfiguration->value => new self($json),
            Standard::DidWeb->value => new self(
                new HeaderRule(self::TYPE, HeaderRequirement::Recommended, 'RFC 9110 §8.3 / DID Core 1.0 §6', ['application/json', 'application/did+json', 'application/did+ld+json']),
                new HeaderRule(self::ORIGIN, HeaderRequirement::Recommended, 'did:web, CORS Policy Considerations', ['*'], comparison: HeaderValueComparison::SingleExact),
            ),
            Standard::Mud->value => new self(
                new HeaderRule(self::TYPE, HeaderRequirement::Recommended, self::HTTP, ['application/json', 'application/mud+json']),
            ),
            Standard::AppleAssociation->value => new self($json),
            Standard::AgentCard->value => new self(
                $json,
                new HeaderRule('Cache-Control', HeaderRequirement::Recommended, 'A2A 1.0.1 §8.6'),
                new HeaderRule('Cache-Control', HeaderRequirement::Recommended, 'A2A 1.0.1 §8.6', parameter: 'max-age'),
                new HeaderRule('ETag', HeaderRequirement::Recommended, 'A2A 1.0.1 §8.6'),
                new HeaderRule('Last-Modified', HeaderRequirement::Optional, 'A2A 1.0.1 §8.6'),
            ),
            Standard::NodeInfo->value => new self($json),
            Standard::Nostr->value => new self(
                $json,
                new HeaderRule(self::ORIGIN, HeaderRequirement::Recommended, 'NIP-05, CORS', ['*'], comparison: HeaderValueComparison::SingleExact),
            ),
            Standard::TdmRep->value => new self($json),
            Standard::Microsoft->value => new self(
                $json,
                new HeaderRule(self::TYPE, HeaderRequirement::Optional, 'Microsoft Entra, Verify a new domain', ['utf-8'], 'charset'),
            ),
            Standard::PrivacySandboxAttestations->value => new self($json),
            Standard::RelatedWebsiteSet->value => new self($json),
            Standard::Tpcd->value => new self($json),
        ];
    }
}
