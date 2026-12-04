<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

use Alianet\WellKnown\Capability\PathStrategy;
use Alianet\WellKnown\Http\Origin;
use DateTimeImmutable;
use LogicException;

enum Standard: string implements EndpointDefinition, DocumentProvider, Validator, Renderer
{
    case Security = 'security.txt';
    case AssetLinks = 'assetlinks.json';
    case Gpc = 'gpc.json';
    case MtaSts = 'mta-sts.txt';
    case AppleAssociation = 'apple-app-site-association';

    case OAuthServer = 'oauth-authorization-server';
    case OAuthResource = 'oauth-protected-resource';
    case OpenId = 'openid-configuration';
    case Jwks = 'jwks.json';
    case WebAuthn = 'webauthn';
    case AgentCard = 'agent-card.json';
    case ApiCatalog = 'api-catalog';
    case Funding = 'funding-manifest-urls';
    case NodeInfo = 'nodeinfo';
    case DidWeb = 'did.json';
    case Nostr = 'nostr.json';
    case Atproto = 'atproto-did';
    case AppleMerchant = 'apple-developer-merchantid-domain-association';
    case AppleMerchantTxt = 'apple-developer-merchantid-domain-association.txt';
    case MatrixClient = 'matrix/client';
    case MatrixServer = 'matrix/server';
    case TdmRep = 'tdmrep.json';
    case Microsoft = 'microsoft-identity-association.json';

    private const array REFERENCES = [
        self::Security->value => 'https://www.rfc-editor.org/rfc/rfc9116.html#section-2',
        self::MtaSts->value => 'https://www.rfc-editor.org/rfc/rfc8461.html#section-3.2',
        self::Gpc->value => 'https://www.w3.org/TR/2026/WD-gpc-20260924/#gpc-support-representation',
        self::AssetLinks->value => 'https://developers.google.com/digital-asset-links/v1/statements',
        self::AppleAssociation->value => 'https://developer.apple.com/documentation/xcode/supporting-associated-domains',
        self::OAuthServer->value => 'https://www.rfc-editor.org/rfc/rfc8414.html',
        self::OAuthResource->value => 'https://www.rfc-editor.org/rfc/rfc9728.html',
        self::OpenId->value => 'https://openid.net/specs/openid-connect-discovery-1_0.html',
        self::Jwks->value => 'https://www.rfc-editor.org/rfc/rfc7517.html',
        self::WebAuthn->value => 'https://www.w3.org/TR/webauthn-3/#sctn-validating-related-origins',
        self::AgentCard->value => 'https://a2a-protocol.org/latest/specification/',
        self::ApiCatalog->value => 'https://www.rfc-editor.org/rfc/rfc9727.html',
        self::Funding->value => 'https://fundingjson.org/',
        self::NodeInfo->value => 'https://nodeinfo.diaspora.software/protocol.html',
        self::Nostr->value => 'https://github.com/nostr-protocol/nips/blob/master/05.md',
        self::DidWeb->value => 'https://w3c-ccg.github.io/did-method-web/',
        self::Atproto->value => 'https://atproto.com/specs/handle#https-well-known-method',
        self::AppleMerchant->value => 'https://developer.apple.com/documentation/applepaywebmerchantregistrationapi/'
                . 'preparing-merchant-domains-for-verification',
        self::AppleMerchantTxt->value => 'https://developer.apple.com/documentation/technotes/'
                . 'tn3103-apple-pay-on-the-web-troubleshooting-guide',
        self::MatrixClient->value => 'https://spec.matrix.org/v1.19/client-server-api/#getwell-knownmatrixclient',
        self::MatrixServer->value => 'https://spec.matrix.org/v1.19/server-server-api/#resolving-server-names',
        self::TdmRep->value => 'https://www.w3.org/community/reports/tdmrep/CG-FINAL-tdmrep-20240510/#sec-tdm-file',
        self::Microsoft->value => 'https://learn.microsoft.com/en-us/entra/identity-platform/'
                . 'howto-configure-publisher-domain',
    ];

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
        return match ($this) {
            self::OAuthServer, self::OAuthResource => PathStrategy::WellKnownBeforeIdentifierPath,
            self::OpenId => PathStrategy::WellKnownAfterIdentifierPath,
            default => PathStrategy::Fixed,
        };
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
        return match ($this) {
            self::Security => 'text/plain; charset=utf-8',
            self::MtaSts => 'text/plain; charset=us-ascii',
            self::Funding, self::Atproto, self::AppleMerchant, self::AppleMerchantTxt => 'text/plain',
            self::ApiCatalog => 'application/linkset+json; profile="https://www.rfc-editor.org/info/rfc9727"',
            self::Jwks => 'application/jwk-set+json',
            default => 'application/json',
        };
    }

    public function reference(): string
    {
        return self::REFERENCES[$this->value];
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
            $this->encode($fields, $now, $profile);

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
        return new RenderedDocument($this->mediaType(), $this->encode($this->fields($document), $now, $profile));
    }

    private function boundPath(Fields $fields, Document $document, string $origin, ValidationProfile $profile): string
    {
        $this->validatePublication($fields, $document, $origin, $profile);

        $strategy = $this->pathStrategy();
        if ($strategy === PathStrategy::Fixed) {
            return $this->path();
        }

        $identifier = $this === self::OAuthResource ? 'resource' : 'issuer';

        return $this->identifierPath($fields, $identifier, $origin, $profile, $strategy);
    }

    private function identifierPath(
        Fields $fields,
        string $identifier,
        string $origin,
        ValidationProfile $profile,
        PathStrategy $strategy,
    ): string {
        $uri = Discovery::identifier($fields, $identifier, $profile);
        $path = (string) parse_url($uri, \PHP_URL_PATH);
        $identifierOrigin = Origin::fromString(substr($uri, 0, \strlen($uri) - \strlen($path)));
        if ($identifierOrigin->key() !== Origin::fromString($origin)->key()) {
            $fields->fail($identifier, 'origin_mismatch', 'The identifier must use the publication origin.');
        }
        $path = rtrim($path, '/');

        return $strategy === PathStrategy::WellKnownAfterIdentifierPath
            ? $path . $this->path() : $this->path() . $path;
    }

    private function validatePublication(
        Fields $fields,
        Document $document,
        string $origin,
        ValidationProfile $profile,
    ): void {
        if ($this === self::Atproto) {
            Atproto::validatePublication($fields, $profile);
        }

        if ($this === self::DidWeb) {
            DidWeb::validatePublication($fields, Origin::fromString($origin));
        }

        $canonical = $document->fields['canonical'] ?? null;
        if (
            $this === self::Security && $canonical !== null
            && (!\is_array($canonical) || !\in_array($origin . $this->path(), $canonical, true))
        ) {
            $fields->fail(
                'canonical',
                'origin_mismatch',
                'The security.txt Canonical field must include its public URI.',
            );
        }

        if ($this !== self::ApiCatalog) {
            return;
        }

        $anchor = Discovery::catalogAnchor($fields, $profile);
        $anchorOrigin = Origin::fromString(substr($anchor, 0, -\strlen($this->path())));
        if ($anchorOrigin->key() === Origin::fromString($origin)->key()) {
            return;
        }

        $fields->fail('anchor', 'origin_mismatch', 'The catalog anchor must match its publication URL.');
    }

    private function fields(Document $document): Fields
    {
        $fields = new Fields($document->fields, $this->reference());
        if ($document->endpoint !== $this->id()) {
            $fields->fail('', 'endpoint_mismatch', 'The document belongs to a different endpoint.');
        }

        return $fields;
    }

    private function encode(Fields $fields, ?DateTimeImmutable $now, ValidationProfile $profile): string
    {
        return match ($this) {
            self::Security => SecurityTxt::encode($fields, $now ?? new DateTimeImmutable(), $profile),
            self::MtaSts => MtaSts::encode($fields),
            self::Gpc, self::AssetLinks, self::DidWeb, self::Nostr => $this->encodeJson($fields),
            self::AppleAssociation => $this->appleAssociation($fields),
            default => Discovery::encode($this, $fields, $profile),
        };
    }

    private function encodeJson(Fields $fields): string
    {
        return self::json(match ($this) {
            self::Gpc => $this->gpc($fields),
            self::AssetLinks => AssetLinks::data($fields),
            self::DidWeb => DidWeb::data($fields),
            self::Nostr => Nostr::data($fields),
            default => throw new LogicException('Unexpected document type.'),
        });
    }

    /** @return array{gpc: bool, lastUpdate: string} */
    private function gpc(Fields $fields): array
    {
        $fields->only('gpc', 'lastUpdate');
        $gpc = $fields->bool('gpc');
        $fields->date('lastUpdate', allowDateOnly: true);

        return ['gpc' => $gpc, 'lastUpdate' => $fields->string('lastUpdate')];
    }

    private function appleAssociation(Fields $fields): string
    {
        $body = self::json(AppleAssociation::data($fields));
        if (\strlen($body) > 131072) {
            $fields->fail('', 'document_too_large', 'The association file exceeds 128 KiB.');
        }

        return $body;
    }

    /** @param array<array-key, mixed> $data */
    private static function json(array $data): string
    {
        return json_encode($data, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE) . "\n";
    }
}
