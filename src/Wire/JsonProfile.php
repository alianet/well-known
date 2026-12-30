<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Wire;

use Alianet\WellKnown\Document\DidConfiguration;
use Alianet\WellKnown\Document\Fields;
use Alianet\WellKnown\Document\InvalidDocument;
use Alianet\WellKnown\Document\Severity;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\EndpointUri;
use Alianet\WellKnown\Http\Origin;
use Alianet\WellKnown\Wire\Model\JsonKind;
use Alianet\WellKnown\Wire\Model\JsonValue;
use SensitiveParameter;

/** @internal One assessment per tree. Never interpret extension values. */
final class JsonProfile
{
    /**
     * @var list<Diagnostic>
     */
    private array $issues = [];

    private ?JwkSetAssessment $jwkSet = null;

    private ?GpcAssessment $gpc = null;

    private ParseOutcome $outcome = ParseOutcome::Parsed;

    /** @param literal-string $reference */
    public function __construct(private readonly string $reference, private readonly ValidationProfile $profile) {}

    public static function containsPrivateMaterial(#[SensitiveParameter] JsonValue $root): bool
    {
        $rules = new self('OpenID Federation 1.0 §3', ValidationProfile::Strict);
        (new JwkProfile($rules))->guard($root);

        return $rules->outcome !== ParseOutcome::Parsed;
    }

    /** @return ParseResult<JsonValue|null> */
    public function check(Standard $standard, #[SensitiveParameter] JsonValue $root, #[SensitiveParameter] string $bytes, #[SensitiveParameter] string $mime): ParseResult
    {
        $list = \in_array($standard, [Standard::AssetLinks, Standard::TrafficAdvice, Standard::TdmRep, Standard::HttpOpportunistic], true);
        if ($root->kind !== ($list ? JsonKind::Array : JsonKind::Object)) {
            $this->invalid($root, ParseCode::InvalidShape);
        } elseif ($standard === Standard::DidConfiguration) {
            $this->domainLinkage($root, $bytes);
        } elseif (\in_array($standard, [Standard::Mud, Standard::Tpcd, Standard::RelatedWebsiteSet, Standard::PrivacySandboxAttestations], true)) {
            $this->legacy($standard, $root, $bytes);
        } else {
            match ($standard) {
                Standard::OpenId, Standard::JwtVcIssuer, Standard::SsfConfiguration, Standard::Uma2Configuration, Standard::NfvOAuthServer, Standard::OAuthServer, Standard::OAuthResource, Standard::Jwks, Standard::DidWeb
                    => $this->identity($standard, $root, $mime),
                default => $this->apply($standard, $root),
            };
        }

        return $this->result($root);
    }

    public function invalid(#[SensitiveParameter] JsonValue $node, ParseCode $code = ParseCode::InvalidField): void
    {
        if ($this->outcome !== ParseOutcome::LimitExceeded) {
            $this->outcome = ParseOutcome::Invalid;
        }
        $message = match ($code) {
            ParseCode::MissingField => 'Missing required member.',
            ParseCode::InvalidShape => 'Unexpected JSON structure.',
            default => 'Invalid member value.',
        };
        $this->issues[] = new Diagnostic($code, $node->line, $message, $this->reference);
    }

    public function missing(#[SensitiveParameter] JsonValue $object, #[SensitiveParameter] string $name): void
    {
        if ($this->outcome !== ParseOutcome::LimitExceeded) {
            $this->outcome = ParseOutcome::Invalid;
        }
        $this->issues[] = new Diagnostic(ParseCode::MissingField, $object->line, MissingFieldMessages::json($name), $this->reference);
    }

    public function limit(#[SensitiveParameter] JsonValue $node): void
    {
        $this->outcome = ParseOutcome::LimitExceeded;
        $this->issues[] = new Diagnostic(ParseCode::DecoderWorkLimit, $node->line, 'Decoder work limit exceeded.', $this->reference);
    }

    public function unsupported(#[SensitiveParameter] JsonValue $node, ParseCode $code = ParseCode::UnsupportedVersion): void
    {
        if ($this->outcome === ParseOutcome::Parsed) {
            $this->outcome = ParseOutcome::Unsupported;
        }
        $this->issues[] = new Diagnostic($code, $node->line, 'Unsupported document variant.', $this->reference);
    }

    public function field(#[SensitiveParameter] JsonValue $object, #[SensitiveParameter] string $key, JsonKind $kind, bool $optional = false): ?JsonValue
    {
        $node = $object->member($key);
        if ($node === null) {
            if (!$optional) {
                $this->missing($object, $key);
            }
            return null;
        }
        if ($node->kind !== $kind) {
            $this->invalid($node, ParseCode::InvalidShape);
            return null;
        }

        return $node;
    }

    /** @param (callable(string): bool)|null $valid */
    public function text(#[SensitiveParameter] JsonValue $object, #[SensitiveParameter] string $key, ?callable $valid = null, bool $optional = false): ?string
    {
        $node = $this->field($object, $key, JsonKind::String, $optional);
        if ($node === null) {
            return null;
        }
        $value = (string) $node->scalar();
        if (trim($value) === '' || ($valid !== null && !$valid($value))) {
            $this->invalid($node);
            return null;
        }

        return $value;
    }

    /** @param (callable(string): bool)|null $valid */
    public function strings(#[SensitiveParameter] JsonValue $object, #[SensitiveParameter] string $key, ?callable $valid = null, bool $empty = false): void
    {
        $list = $this->field($object, $key, JsonKind::Array);
        if ($list === null) {
            return;
        }

        $this->stringList($list, $valid, $empty);
    }

    /** @return iterable<JsonValue> */
    public function objects(#[SensitiveParameter] JsonValue $object, #[SensitiveParameter] ?string $key = null, bool $empty = false): iterable
    {
        $list = $key === null ? $object : $this->field($object, $key, JsonKind::Array);
        if ($list === null) {
            return;
        }
        if (!$empty && $list->children() === []) {
            $this->invalid($list);
        }
        foreach ($list->children() as $item) {
            if ($item->kind === JsonKind::Object) {
                yield $item;
            } else {
                $this->invalid($item, ParseCode::InvalidShape);
            }
        }
    }

    public function url(#[SensitiveParameter] string $value, bool $secure = true): bool
    {
        return preg_match('~^https?://[^/?#]+~i', $value, $parts) === 1
            && EndpointUri::hasAbsoluteUriSyntax($value)
            && ($secure ? $this->secureOrigin($parts[0]) : Origin::tryFromString($parts[0]) !== null);
    }

    /** @param (callable(string): bool)|null $valid */
    public function stringList(#[SensitiveParameter] JsonValue $list, ?callable $valid = null, bool $empty = false): void
    {
        if ($list->kind !== JsonKind::Array || (!$empty && $list->children() === [])) {
            $this->invalid($list, ParseCode::InvalidShape);
            return;
        }
        foreach ($list->children() as $item) {
            $value = (string) $item->scalar();
            if ($item->kind === JsonKind::String && trim($value) !== '' && ($valid === null || $valid($value))) {
                continue;
            }

            $this->invalid($item);
        }
    }

    /** @param literal-string $message */
    public function warning(#[SensitiveParameter] JsonValue $node, ParseCode $code, string $message): void
    {
        $this->issues[] = new Diagnostic($code, $node->line, $message, $this->reference, Severity::Warning);
    }

    private function domainLinkage(#[SensitiveParameter] JsonValue $root, #[SensitiveParameter] string $bytes): void
    {
        (new JwkProfile($this))->guard($root);
        $data = json_decode($bytes, true);
        if (!\is_array($data) || $root->member('linked_dids')?->kind !== JsonKind::Array) {
            $this->invalid($root);
            return;
        }

        // Structure only: the caller evaluates validity periods with its own clock.
        try {
            DidConfiguration::structure(new Fields($data, $this->reference), $this->profile);
        } catch (InvalidDocument) {
            $this->invalid($root);
        }
    }

    /** @return ParseResult<JsonValue|null> */
    private function result(#[SensitiveParameter] JsonValue $root): ParseResult
    {
        return new ParseResult(
            $this->outcome,
            $this->outcome === ParseOutcome::Parsed ? $root : null,
            $this->issues,
            $this->outcome === ParseOutcome::Parsed ? $this->jwkSet : null,
            $this->outcome === ParseOutcome::Parsed ? $this->gpc : null
        );
    }

    private function identity(Standard $standard, #[SensitiveParameter] JsonValue $root, #[SensitiveParameter] string $mime): void
    {
        $keys = new JwkProfile($this);
        $keys->guard($root);
        if ($this->outcome === ParseOutcome::LimitExceeded) {
            return;
        }
        match ($standard) {
            Standard::Jwks => $this->assessSet($root),
            Standard::DidWeb => (new DidProfile($this, $keys, $this->profile))->check($root, $mime === 'application/did+ld+json'),
            Standard::SsfConfiguration => (new MetadataProfile($this))->ssf($root),
            default => (new MetadataProfile($this))->check($standard, $root),
        };
    }

    private function assessSet(#[SensitiveParameter] JsonValue $root): void
    {
        $accepted = [];
        foreach ($this->objects($root, 'keys', true) as $key) {
            $local = new self($this->reference, $this->profile);
            (new JwkProfile($local))->key($key);
            if ($local->outcome === ParseOutcome::Parsed) {
                $accepted[] = $key;
                continue;
            }
            foreach ($local->issues as $issue) {
                $this->issues[] = new Diagnostic(
                    $issue->code,
                    $issue->line,
                    $issue->code === ParseCode::MissingField ? $issue->message : 'JWK skipped from the assessed view.',
                    $this->reference,
                    Severity::Warning
                );
            }
        }
        $this->jwkSet = new JwkSetAssessment($accepted);
    }

    private function apply(Standard $standard, #[SensitiveParameter] JsonValue $root): void
    {
        match ($standard) {
            Standard::AgentCard => (new ApplicationProfile($this))->agent($root),
            Standard::AssetLinks => (new ApplicationProfile($this))->assets($root),
            Standard::AppleAssociation => (new ApplicationProfile($this))->apple($root),
            Standard::WebAuthn => (new ApplicationProfile($this))->relatedOrigins($root),
            Standard::Nostr => (new ApplicationProfile($this))->nostr($root),
            Standard::Microsoft => (new ApplicationProfile($this))->microsoft($root),
            default => $this->discovery($standard, $root),
        };
    }

    private function discovery(Standard $standard, #[SensitiveParameter] JsonValue $root): void
    {
        match ($standard) {
            Standard::ApiCatalog => (new DiscoveryProfile($this, $this->profile))->catalog($root),
            Standard::NodeInfo => (new NodeInfoProfile($this))->check($root),
            Standard::MatrixClient => (new DiscoveryProfile($this, $this->profile))->matrix($root),
            Standard::MatrixServer => $this->text($root, 'm.server', EndpointUri::matrixServer(...)),
            Standard::Terraform => (new DiscoveryProfile($this, $this->profile))->terraform($root),
            Standard::OpenResourceDiscovery => (new DiscoveryProfile($this, $this->profile))->ord($root),
            default => $this->policy($standard, $root),
        };
    }

    private function policy(Standard $standard, #[SensitiveParameter] JsonValue $root): void
    {
        match ($standard) {
            Standard::TrafficAdvice => (new PolicyProfile($this))->traffic($root),
            Standard::TdmRep => (new PolicyProfile($this))->tdm($root),
            Standard::Gpc => $this->gpc($root),
            Standard::HttpOpportunistic => (new PolicyProfile($this))->opportunistic($root),
            default => $this->unsupported($root, ParseCode::UnsupportedRepresentation),
        };
    }

    private function secureOrigin(#[SensitiveParameter] string $value): bool
    {
        $origin = Origin::tryFromString($value);

        return $origin !== null && ($origin->scheme === 'https' || $this->profile !== ValidationProfile::Strict);
    }

    private function legacy(Standard $standard, #[SensitiveParameter] JsonValue $root, #[SensitiveParameter] string $bytes): void
    {
        if ($standard === Standard::PrivacySandboxAttestations) {
            $version = $root->member('attestation_parser_version');
            if ($version !== null && \is_string($version->scalar()) && preg_match('/^[0-9]+$/D', $version->scalar()) === 1
                && $version->scalar() !== '1') {
                $this->unsupported($version);
                return;
            }
        }

        // These retired profiles publish a supplied file unchanged. Reuse the file checks only.
        $file = $standard->provide(['mediaType' => $standard->mediaType(), 'content' => $bytes]);
        try {
            $standard->render($file, profile: $this->profile);
        } catch (InvalidDocument) {
            $this->invalid($root);
        }
    }

    private function gpc(#[SensitiveParameter] JsonValue $root): void
    {
        $this->gpc = new GpcAssessment($this->gpcSupport($root), $this->gpcDate($root));
    }

    private function gpcSupport(#[SensitiveParameter] JsonValue $root): ?bool
    {
        $support = $root->member('gpc');
        if ($support?->kind === JsonKind::Boolean) {
            return (bool) $support->scalar();
        }
        $this->warning($support ?? $root, ParseCode::UnknownGpcSupport, 'GPC support is unknown.');
        return null;
    }

    private function gpcDate(#[SensitiveParameter] JsonValue $root): ?string
    {
        $date = $root->member('lastUpdate');
        $value = $date?->kind === JsonKind::String ? (string) $date->scalar() : null;
        if ($value !== null && TextSyntax::timestamp(\strlen($value) === 10 ? $value . 'T00:00:00Z' : $value)) {
            return $value;
        }
        $this->warning($date ?? $root, ParseCode::UnknownGpcDate, 'GPC last update is unknown.');
        return null;
    }

}
