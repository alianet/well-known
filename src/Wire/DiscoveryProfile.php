<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Wire;

use Alianet\WellKnown\Document\OpenResourceDiscovery;
use Alianet\WellKnown\Document\ServiceReference;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\EndpointUri;
use Alianet\WellKnown\Wire\Model\JsonKind;
use Alianet\WellKnown\Wire\Model\JsonValue;
use SensitiveParameter;

/** @internal Protocol-specific assessment using the shared JSON diagnostics. */
final readonly class DiscoveryProfile
{
    public function __construct(private JsonProfile $rules, private ValidationProfile $profile) {}

    public function catalog(#[SensitiveParameter] JsonValue $root): void
    {
        $found = false;
        foreach ($this->rules->objects($root, 'linkset') as $context) {
            $this->rules->text($context, 'anchor', self::uriReference(...), true);
            $found = $found || self::hasLink($context);
            if ($context->member('item') === null) {
                continue;
            }

            foreach ($this->rules->objects($context, 'item') as $item) {
                $this->rules->text($item, 'href', self::uriReference(...));
            }
        }
        if ($found) {
            return;
        }

        $this->rules->missing($root, '@catalog-link');
    }

    public function matrix(#[SensitiveParameter] JsonValue $root): void
    {
        foreach (['m.homeserver', 'm.identity_server'] as $name) {
            $server = $this->rules->field($root, $name, JsonKind::Object, $name !== 'm.homeserver');
            if ($server === null) {
                continue;
            }

            $this->rules->text($server, 'base_url', fn(string $v): bool => $this->rules->url($v) && strpbrk($v, '?#') === false);
        }
    }

    public function terraform(#[SensitiveParameter] JsonValue $root): void
    {
        foreach ($root->children() as $service) {
            $id = (string) $service->name();
            if (preg_match('/^[a-z][a-z0-9-]*\\.v[1-9][0-9]*$/D', $id) !== 1) {
                $this->rules->invalid($service);
                continue;
            }
            if ($id === 'login.v1') {
                $this->login($service);
                continue;
            }
            if ($service->kind !== JsonKind::String || !$this->serviceReference((string) $service->scalar())) {
                $this->rules->invalid($service);
            }
            if (\in_array($id, ['modules.v1', 'providers.v1'], true)) {
                continue;
            }

            $this->rules->warning($service, ParseCode::UnassessedService, 'Service reference preserved; protocol semantics are not assessed.');
        }
    }

    public function ord(#[SensitiveParameter] JsonValue $root): void
    {
        if ($root->member('openResourceDiscoveryV1') === null) {
            foreach ($root->children() as $node) {
                if (preg_match('/^openResourceDiscoveryV[0-9]+$/D', (string) $node->name()) === 1) {
                    $this->rules->unsupported($node);
                    return;
                }
            }
        }
        $v1 = $this->rules->field($root, 'openResourceDiscoveryV1', JsonKind::Object);
        if ($v1 === null) {
            return;
        }

        $this->ordDocuments($root, $v1);
    }

    private static function hasLink(#[SensitiveParameter] JsonValue $context): bool
    {
        foreach ($context->children() as $relation) {
            if ($relation->kind !== JsonKind::Array) {
                continue;
            }
            foreach ($relation->children() as $link) {
                $href = $link->member('href');
                if ($href?->kind === JsonKind::String && self::uriReference((string) $href->scalar())) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function uriReference(#[SensitiveParameter] string $value): bool
    {
        if (preg_match('~^[^/?#]*:~', $value) === 1) {
            return EndpointUri::hasAbsoluteUriSyntax($value);
        }

        return $value !== '' && EndpointUri::hasAbsoluteUriSyntax('https://example.invalid/' . $value);
    }

    private function serviceReference(#[SensitiveParameter] string $value): bool
    {
        return trim($value) !== '' && ServiceReference::validReference($value, $this->profile);
    }

    private function login(#[SensitiveParameter] JsonValue $login): void
    {
        if ($login->kind !== JsonKind::Object) {
            $this->rules->invalid($login, ParseCode::InvalidShape);
            return;
        }
        $this->rules->text($login, 'client');
        $grants = $login->member('grant_types');
        $authzCode = $grants === null;
        if ($grants !== null) {
            $this->rules->strings($login, 'grant_types', empty: true);
            foreach ($grants->children() as $grant) {
                if ($grant->scalar() === 'authz_code') {
                    $authzCode = true;
                } elseif ($grant->kind === JsonKind::String) {
                    $this->rules->warning($grant, ParseCode::UnassessedGrant, 'Grant preserved; grant semantics are not assessed.');
                }
            }
        }
        $this->rules->text($login, 'authz', $this->serviceReference(...), !$authzCode);
        $this->rules->text($login, 'token', $this->serviceReference(...), !$authzCode);
        $ports = $this->rules->field($login, 'ports', JsonKind::Array, true);
        if ($ports === null || $this->portRange($ports->children())) {
            return;
        }

        $this->rules->invalid($ports);
    }

    /** @param list<JsonValue> $ports */
    private function portRange(array $ports): bool
    {
        if (\count($ports) !== 2) {
            return false;
        }
        foreach ($ports as $port) {
            if ($port->kind !== JsonKind::Number || preg_match('/^[1-9][0-9]{0,4}$/D', (string) $port->scalar()) !== 1) {
                return false;
            }
        }

        return (int) $ports[0]->scalar() <= (int) $ports[1]->scalar() && (int) $ports[1]->scalar() <= 65535;
    }

    private function ordDocuments(#[SensitiveParameter] JsonValue $root, #[SensitiveParameter] JsonValue $v1): void
    {
        $this->rules->text($root, 'baseUrl', $this->rules->url(...), true);
        if ($v1->member('documents') === null) {
            return;
        }
        foreach ($this->rules->objects($v1, 'documents', true) as $doc) {
            $this->rules->text($doc, 'url', $this->serviceReference(...));
            $this->rules->text($doc, 'perspective', static fn(string $v): bool => preg_match(OpenResourceDiscovery::PERSPECTIVE, $v) === 1, true);
            foreach ($this->rules->objects($doc, 'accessStrategies') as $strategy) {
                $type = $this->rules->text($strategy, 'type', static fn(string $v): bool
                    => \in_array($v, ['open', 'basic-auth', 'custom'], true) || preg_match(OpenResourceDiscovery::ID, $v) === 1);
                if ($type !== 'custom') {
                    continue;
                }

                $this->rules->text($strategy, 'customType', static fn(string $v): bool
                    => \strlen($v) <= 255 && preg_match('/^[a-z0-9]+(?:\.[a-z0-9]+)*:[a-zA-Z0-9._-]+:v[0-9]+$/D', $v) === 1);
            }
        }
    }
}
