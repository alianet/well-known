<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Wire;

use Alianet\WellKnown\Document\DidWeb;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\EndpointUri;
use Alianet\WellKnown\Wire\Model\JsonKind;
use Alianet\WellKnown\Wire\Model\JsonValue;
use SensitiveParameter;

/** @internal */
final readonly class DidProfile
{
    private const string CONTEXT = 'https://www.w3.org/ns/did/v1';

    public function __construct(private JsonProfile $rules, private JwkProfile $keys, private ValidationProfile $profile) {}

    public function check(JsonValue $root, bool $linked): void
    {
        $this->context($root, $linked);
        $this->rules->text($root, 'id', $this->web(...));
        if ($root->member('alsoKnownAs') !== null) {
            $this->rules->strings($root, 'alsoKnownAs', EndpointUri::hasAbsoluteUriSyntax(...));
        }
        foreach ($this->values($root, 'controller', true) as $controller) {
            if (self::did((string) $controller->scalar())) {
                continue;
            }

            $this->rules->invalid($controller);
        }
        $this->services($root);
        $this->relationships($root);
    }

    private function services(JsonValue $root): void
    {
        if ($root->member('service') === null) {
            return;
        }
        $services = [];
        foreach ($this->rules->objects($root, 'service') as $service) {
            $this->service($service);
            $id = $service->member('id');
            if ($id?->kind !== JsonKind::String) {
                continue;
            }
            $key = (string) $id->scalar();
            if (isset($services[$key])) {
                $this->rules->invalid($id, ParseCode::DuplicateField);
            }
            $services[$key] = true;
        }
    }

    private function relationships(JsonValue $root): void
    {
        $definitions = [];
        foreach (['verificationMethod', ...DidWeb::RELATIONSHIPS] as $name) {
            $list = $this->rules->field($root, $name, JsonKind::Array, true);
            $this->methodCollection($list, $name === 'verificationMethod', $definitions);
        }
    }

    /** @param array<string, string> $definitions */
    private function methodCollection(?JsonValue $list, bool $definitionsOnly, array &$definitions): void
    {
        $seen = [];
        foreach ($list?->children() ?? [] as $item) {
            $id = $this->methodEntry($item, $definitionsOnly);
            if ($id?->kind !== JsonKind::String) {
                continue;
            }
            $key = (string) $id->scalar();
            if (isset($seen[$key])) {
                $this->rules->invalid($id, ParseCode::DuplicateField);
            }
            $seen[$key] = true;
            if ($item->kind !== JsonKind::Object) {
                continue;
            }
            $this->methodDefinition($item, $id, $definitions);
        }
    }

    private function methodEntry(JsonValue $item, bool $definitionsOnly): ?JsonValue
    {
        if ($item->kind === JsonKind::Object) {
            $this->method($item);
            return $item->member('id');
        }
        if ($definitionsOnly || !self::relationshipReference((string) $item->scalar())) {
            $this->rules->invalid($item);
        }

        return $item;
    }

    /** @param array<string, string> $definitions */
    private function methodDefinition(JsonValue $item, JsonValue $id, array &$definitions): void
    {
        $key = (string) $id->scalar();
        $definition = self::definition($item);
        if (isset($definitions[$key]) && $definitions[$key] !== $definition) {
            $this->rules->invalid($id, ParseCode::DuplicateField);
        }
        $definitions[$key] = $definition;
    }

    private static function definition(JsonValue $value): string
    {
        $children = [];
        foreach ($value->children() as $child) {
            $children[] = serialize([$child->name(), self::definition($child)]);
        }
        if ($value->kind === JsonKind::Object) {
            sort($children, \SORT_STRING);
        }

        // Ignore source locations and map order without changing the model.
        return serialize([$value->kind->value, $value->scalar(), $children]);
    }

    private function context(JsonValue $root, bool $linked): void
    {
        $context = $root->member('@context');
        if ($context === null) {
            if ($linked) {
                $this->rules->missing($root, '@context');
            }
            return;
        }
        $items = $context->kind === JsonKind::Array ? $context->children() : [$context];
        if ($items === [] || $items[0]->scalar() !== self::CONTEXT) {
            $this->rules->invalid($context);
        }
        foreach ($items as $item) {
            if ($item->kind === JsonKind::Object || EndpointUri::hasAbsoluteUriSyntax((string) $item->scalar())) {
                continue;
            }

            $this->rules->invalid($item);
        }
    }

    private function method(JsonValue $method): void
    {
        $this->rules->text($method, 'id', self::methodIdentifier(...));
        $this->rules->text($method, 'controller', self::did(...));
        $type = $this->rules->text($method, 'type');
        $jwk = $this->rules->field($method, 'publicKeyJwk', JsonKind::Object, true);
        $multi = $this->rules->text($method, 'publicKeyMultibase', optional: true);
        if ($jwk !== null) {
            $this->keys->key($jwk);
        }
        if (($multi === null || $jwk === null)
            && ($jwk !== null || !\in_array($type, ['JsonWebKey', 'JsonWebKey2020'], true))
            && ($multi !== null || !\in_array($type, ['Multikey', 'Ed25519VerificationKey2020'], true))) {
            return;
        }

        $this->rules->invalid($method);
    }

    private function service(JsonValue $service): void
    {
        $this->rules->text($service, 'id', EndpointUri::hasAbsoluteUriSyntax(...));
        foreach ($this->values($service, 'type') as $item) {
            if ($item->kind === JsonKind::String && trim((string) $item->scalar()) !== '') {
                continue;
            }

            $this->rules->invalid($item);
        }
        foreach ($this->values($service, 'serviceEndpoint') as $item) {
            if ($item->kind === JsonKind::Object || EndpointUri::hasAbsoluteUriSyntax((string) $item->scalar())) {
                continue;
            }

            $this->rules->invalid($item);
        }
    }

    /** @return list<JsonValue> */
    private function values(JsonValue $object, string $name, bool $optional = false): array
    {
        $value = $object->member($name);
        if ($value === null) {
            if (!$optional) {
                $this->rules->missing($object, $name);
            }
            return [];
        }
        if ($value->kind !== JsonKind::Array) {
            return [$value];
        }
        if ($value->children() === []) {
            $this->rules->invalid($value);
        }

        return $value->children();
    }

    private function web(#[SensitiveParameter] string $id): bool
    {
        $host = explode(':', $id, 4)[2] ?? '';

        $origin = DidWeb::authorityOrigin($host);

        return str_starts_with($id, 'did:web:') && self::did($id) && $origin !== null
            && self::webPath($id)
            && ($this->profile !== ValidationProfile::Strict || DidWeb::productionOrigin($origin));
    }

    private static function webPath(#[SensitiveParameter] string $id): bool
    {
        foreach (\array_slice(explode(':', $id), 3) as $segment) {
            if (preg_match('/\A(?:[a-zA-Z0-9._-]|%[0-9a-fA-F]{2})+\z/', $segment) !== 1) {
                return false;
            }

            // Inspect once; retain the encoded identifier in the model. A remaining
            // percent sign would allow another decoding layer to change structure.
            $decoded = rawurldecode($segment);
            if ($decoded === '.' || $decoded === '..'
                || preg_match('/[\x00-\x1f\x7f%\/\\\\?#]/', $decoded) === 1) {
                return false;
            }
        }

        return true;
    }

    private static function did(#[SensitiveParameter] string $id): bool
    {
        return preg_match('/^did:[a-z0-9]+:[a-zA-Z0-9._%:-]+(?<!:)\z/', $id) === 1 && EndpointUri::hasAbsoluteUriSyntax($id);
    }

    private static function methodIdentifier(#[SensitiveParameter] string $id): bool
    {
        return self::didUrl($id);
    }

    private static function relationshipReference(#[SensitiveParameter] string $id): bool
    {
        return self::didUrl($id);
    }

    private static function didUrl(#[SensitiveParameter] string $id): bool
    {
        // DID Core 3.1 plus RFC 3986 path-abempty, query and fragment.
        // did:web requires absolute DID URLs; no profile relaxes this rule.
        $char = '[a-zA-Z0-9._-]|%[0-9a-fA-F]{2}';
        $pchar = "[a-zA-Z0-9._\\~!$&'()*+,;=:@-]|%[0-9a-fA-F]{2}";
        $pattern = "~\\Adid:[a-z0-9]+:(?:$char|:)*(?:$char)"
            . "(?:/(?:$pchar)*)*(?:\\?(?:$pchar|[/?])*)?(?:\\#(?:$pchar|[/?])+)?\\z~";

        return preg_match($pattern, $id) === 1
            && EndpointUri::hasAbsoluteUriSyntax($id);
    }
}
