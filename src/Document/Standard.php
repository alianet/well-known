<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

use Alianet\WellKnown\Capability\PathStrategy;
use Alianet\WellKnown\Http\Origin;
use DateTimeImmutable;

enum Standard: string implements EndpointDefinition, DocumentProvider, Validator, Renderer
{
    case Security = 'security.txt';
    case AssetLinks = 'assetlinks.json';
    case Gpc = 'gpc.json';
    case MtaSts = 'mta-sts.txt';
    case AppleAssociation = 'apple-app-site-association';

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
    case Funding = 'funding-manifest-urls';
    case NodeInfo = 'nodeinfo';
    case OpenIdFederation = 'openid-federation';
    case DidConfiguration = 'did-configuration.json';
    case DidWeb = 'did.json';
    case Nostr = 'nostr.json';
    case Atproto = 'atproto-did';
    case AppleMerchant = 'apple-developer-merchantid-domain-association';
    case AppleMerchantTxt = 'apple-developer-merchantid-domain-association.txt';
    case MatrixClient = 'matrix/client';
    case MatrixServer = 'matrix/server';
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

    public function id(): string
    {
        return $this->value;
    }

    public function path(): string
    {
        return '/.well-known/' . $this->value;
    }

    public function pathStrategy(): PathStrategy
    {
        return Definitions::get($this)->pathStrategy;
    }

    public function publicationPath(
        Document $document,
        string $origin,
        ValidationProfile $profile = ValidationProfile::Strict,
    ): string {
        $fields = $this->fields($document);
        $issue = $this->publicationOriginIssue($origin, $profile);
        if ($issue?->severity === Severity::Error) {
            throw new InvalidDocument($issue);
        }

        return $this->boundPath($fields, $document, $origin, $profile);
    }

    /** @internal Evaluate identifier binding independently of the transport policy. */
    public function contextualPath(Document $document, string $origin, ValidationProfile $profile): string
    {
        return $this->boundPath($this->fields($document), $document, $origin, $profile);
    }

    public function publicationOriginIssue(
        string $origin,
        ValidationProfile $profile = ValidationProfile::Strict,
    ): ?ValidationIssue {
        return PublicationPolicy::issue($this, Origin::fromString($origin), $profile);
    }

    public function mediaType(): string
    {
        return Definitions::get($this)->mediaType;
    }

    public function reference(): string
    {
        return Definitions::get($this)->reference;
    }

    /** @param array<array-key, mixed> $fields */
    public function provide(array $fields): Document
    {
        return new Document($this->id(), $fields);
    }

    public function validate(
        Document $document,
        ?DateTimeImmutable $now = null,
        ValidationProfile $profile = ValidationProfile::Strict,
    ): ValidationResult {
        try {
            $fields = $this->fields($document);
            Definitions::get($this)->encode($fields, $now, $profile);
            Definitions::warnIfWithdrawn($this, $fields);

            return new ValidationResult(...$fields->warnings);
        } catch (InvalidDocument $error) {
            return new ValidationResult($error->issue);
        }
    }

    public function render(
        Document $document,
        ?DateTimeImmutable $now = null,
        ValidationProfile $profile = ValidationProfile::Strict,
    ): RenderedDocument {
        return Definitions::get($this)->encode($this->fields($document), $now, $profile);
    }

    private function boundPath(Fields $fields, Document $document, string $origin, ValidationProfile $profile): string
    {
        $definition = Definitions::get($this);
        if ($definition->binding !== null) {
            ($definition->binding)($fields, new PublicationContext($document, $origin, $profile));
        }

        if ($definition->pathStrategy === PathStrategy::Fixed) {
            return $this->path();
        }

        return $this->identifierPath($fields, $definition, $origin, $profile);
    }

    private function identifierPath(
        Fields $fields,
        StandardDefinition $definition,
        string $origin,
        ValidationProfile $profile,
    ): string {
        $uri = $definition->identifierResolver === null
            ? Discovery::identifier($fields, $definition->identifier, $profile)
            : ($definition->identifierResolver)($fields, $profile);
        $path = (string) parse_url($uri, \PHP_URL_PATH);
        $identifierOrigin = Origin::fromString(substr($uri, 0, \strlen($uri) - \strlen($path)));
        if ($identifierOrigin->key() !== Origin::fromString($origin)->key()) {
            $fields->fail($definition->identifier, 'origin_mismatch', 'The identifier must use the publication origin.');
        }
        $path = rtrim($path, '/');

        return $definition->pathStrategy === PathStrategy::WellKnownAfterIdentifierPath
            ? $path . $this->path() : $this->path() . $path;
    }

    private function fields(Document $document): Fields
    {
        $fields = new Fields($document->fields, $this->reference());
        if ($document->endpoint !== $this->id()) {
            $fields->fail('', 'endpoint_mismatch', 'The document belongs to a different endpoint.');
        }

        return $fields;
    }
}
