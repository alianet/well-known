<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Wire;

use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Wire\Model\JsonValue;
use SensitiveParameter;

/** @implements WireParser<JsonValue> */
final readonly class JsonDocumentParser implements WireParser
{
    private const array REFERENCES = [
        Standard::OpenId->value => 'OpenID Connect Discovery 1.0 §3 / CIBA Core §4',
        Standard::JwtVcIssuer->value => 'draft-ietf-oauth-sd-jwt-vc-28 §4',
        Standard::SsfConfiguration->value => 'OpenID SSF 1.0 §7',
        Standard::Uma2Configuration->value => 'UMA 2.0 Grant §2 / RFC 8414 §2',
        Standard::NfvOAuthServer->value => 'ETSI GS NFV-SEC 022 V2.7.1 §5.1.4',
        Standard::OAuthServer->value => 'RFC 8414 §2',
        Standard::OAuthResource->value => 'RFC 9728 §2',
        Standard::Jwks->value => 'RFC 7517 §§4–5 / RFC 7518 §6',
        Standard::DidConfiguration->value => 'DIF DID Configuration 1.0.0 §§3–4',
        Standard::DidWeb->value => 'DID Core 1.0 §§5–6',
        Standard::AssetLinks->value => 'Digital Asset Links v1, Statement List Syntax',
        Standard::AppleAssociation->value => 'Apple Associated Domains, details / QA1916',
        Standard::AgentCard->value => 'A2A 1.0.1 §4.4',
        Standard::ApiCatalog->value => 'RFC 9727 §4.2 / RFC 9264 §4.2',
        Standard::NodeInfo->value => 'NodeInfo Discovery and schemas 1.0–2.1',
        Standard::MatrixClient->value => 'Matrix 1.19, Client Discovery',
        Standard::MatrixServer->value => 'Matrix 1.19, Resolving server names',
        Standard::WebAuthn->value => 'WebAuthn 3, Validating Related Origins',
        Standard::Nostr->value => 'NIP-05, Discovery',
        Standard::Gpc->value => 'GPC WD 2026-09-24, Support Resource',
        Standard::TdmRep->value => 'TDMRep 3 §6.1',
        Standard::Microsoft->value => 'Microsoft Entra, Verify a new domain',
        Standard::TrafficAdvice->value => 'Traffic Advice, Parsing',
        Standard::Terraform->value => 'Terraform Remote Service Discovery, Service Identifiers',
        Standard::OpenResourceDiscovery->value => 'ORD 1.18.0, Configuration',
        Standard::HttpOpportunistic->value => 'RFC 8164 §2.3',
        Standard::Mud->value => 'draft-ietf-opsawg-mud-01 §15.3, Core file profile',
        Standard::PrivacySandboxAttestations->value => 'Privacy Sandbox, Attestation File',
        Standard::RelatedWebsiteSet->value => 'Related Website Sets, Well-Known Specification',
        Standard::Tpcd->value => 'TPCD Grace Period, Content',
    ];

    public function __construct(
        private Standard $standard,
        private ValidationProfile $profile = ValidationProfile::Strict,
    ) {}

    /** @return ParseResult<JsonValue|null> */
    public function parse(#[SensitiveParameter] string $bytes, ParseContext $context): ParseResult
    {
        if (\strlen($bytes) > $context->limits->maxBytes) {
            return new ParseResult(ParseOutcome::LimitExceeded, null, [
                new Diagnostic(ParseCode::InputBytesLimit, 1, 'Input exceeds the byte limit.', 'RFC 8259 §9'),
            ]);
        }
        if ($context->profileVersion !== 1) {
            return new ParseResult(ParseOutcome::Unsupported, null, [
                new Diagnostic(ParseCode::UnsupportedVersion, 1, 'Unsupported Wire profile version.', 'Wire profile v1'),
            ]);
        }

        $reference = self::REFERENCES[$this->standard->value] ?? null;
        if ($reference === null || !$this->accepts($context->mediaType())) {
            return new ParseResult(ParseOutcome::Unsupported, null, [
                new Diagnostic(ParseCode::UnsupportedRepresentation, 1, 'Unsupported JSON representation.', 'Wire profile v1'),
            ]);
        }

        $result = (new JsonReader($bytes, $context->limits))->read();
        $root = $result->value();
        if ($root === null) {
            return $result;
        }

        return (new JsonProfile($reference, $this->profile))->check($this->standard, $root, $bytes, strtolower((string) $context->mediaType()));
    }

    private function accepts(?string $type): bool
    {
        if ($type === null || $this->standard === Standard::MatrixServer) {
            return true;
        }

        return ResponseHeaderPolicy::forStandard($this->standard)->contentType->matchesValues([$type]);
    }
}
