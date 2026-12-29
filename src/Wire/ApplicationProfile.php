<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Wire;

use Alianet\WellKnown\Document\AssetLinks;
use Alianet\WellKnown\Document\Nostr;
use Alianet\WellKnown\Http\EndpointUri;
use Alianet\WellKnown\Wire\Model\JsonKind;
use Alianet\WellKnown\Wire\Model\JsonValue;
use SensitiveParameter;

/** @internal Protocol-specific assessment using the shared JSON diagnostics. */
final readonly class ApplicationProfile
{
    public function __construct(private JsonProfile $rules) {}

    public function assets(#[SensitiveParameter] JsonValue $root): void
    {
        foreach ($this->rules->objects($root, empty: true) as $entry) {
            if ($entry->member('include') !== null) {
                $this->rules->text($entry, 'include', $this->rules->url(...));
                if ($entry->member('target') !== null || $entry->member('relation') !== null) {
                    $this->rules->invalid($entry);
                }
                continue;
            }

            $this->rules->strings($entry, 'relation', static fn(string $v): bool => preg_match('~^[a-z_]+/[a-z0-9_.]+$~D', $v) === 1);
            $target = $this->rules->field($entry, 'target', JsonKind::Object);
            if ($target === null) {
                continue;
            }

            $this->assetTarget($target);
        }
    }

    public function apple(#[SensitiveParameter] JsonValue $root): void
    {
        $links = $this->rules->field($root, 'applinks', JsonKind::Object, true);
        $found = $links !== null;
        foreach (['webcredentials', 'appclips', 'activitycontinuation'] as $name) {
            $service = $this->rules->field($root, $name, JsonKind::Object, true);
            if ($service === null) {
                continue;
            }

            $found = true;
            $this->rules->strings($service, 'apps', empty: true);
        }
        if (!$found) {
            $this->rules->missing($root, '@apple-services');
        }
        if ($links === null) {
            return;
        }

        $this->rules->field($links, 'apps', JsonKind::Array, true);
        foreach ($this->rules->objects($links, 'details', true) as $detail) {
            $this->appleDetail($detail);
        }
    }

    public function agent(#[SensitiveParameter] JsonValue $root): void
    {
        if ($root->member('supportedInterfaces') === null && $root->member('protocolVersion')?->kind === JsonKind::String) {
            $this->rules->unsupported($root);
            return;
        }
        $supported = false;
        $future = null;
        foreach ($this->rules->objects($root, 'supportedInterfaces') as $interface) {
            $version = $this->rules->text($interface, 'protocolVersion');
            if ($version !== null && $version !== '1.0') {
                $future = $interface;
                continue;
            }
            $supported = true;
            $this->rules->text($interface, 'url', $this->rules->url(...));
            $this->rules->text($interface, 'protocolBinding');
        }
        if (!$supported && $future !== null) {
            $this->rules->unsupported($future);
            return;
        }

        $this->agentFields($root);
    }

    public function nostr(#[SensitiveParameter] JsonValue $root): void
    {
        $key = Nostr::PUBLIC_KEY;
        $names = $this->rules->field($root, 'names', JsonKind::Object);
        foreach ($names?->children() ?? [] as $entry) {
            if (preg_match(Nostr::LOCAL_PART, (string) $entry->name()) === 1
                && $entry->kind === JsonKind::String && preg_match($key, (string) $entry->scalar()) === 1) {
                continue;
            }

            $this->rules->invalid($entry);
        }

        $this->relays($root, $key);
    }

    public function relatedOrigins(#[SensitiveParameter] JsonValue $root): void
    {
        $list = $this->rules->field($root, 'origins', JsonKind::Array);
        foreach ($list?->children() ?? [] as $item) {
            if ($item->kind !== JsonKind::String) {
                $this->rules->invalid($item, ParseCode::InvalidShape);
            } elseif (!EndpointUri::hasAbsoluteUriSyntax((string) $item->scalar())) {
                $this->rules->warning($item, ParseCode::SkippedOrigin, 'Unparseable related origin entry skipped.');
            }
        }
    }

    public function microsoft(#[SensitiveParameter] JsonValue $root): void
    {
        foreach ($this->rules->objects($root, 'associatedApplications') as $app) {
            $this->rules->text($app, 'applicationId', static fn(string $v): bool => preg_match('/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/iD', $v) === 1);
        }
    }

    private function assetTarget(#[SensitiveParameter] JsonValue $target): void
    {
        $namespace = $this->rules->text($target, 'namespace');
        if ($namespace === 'web') {
            $this->rules->text($target, 'site', static fn(string $v): bool => AssetLinks::siteError($v) === null);
        } elseif ($namespace === 'android_app') {
            $this->rules->text($target, 'package_name', static fn(string $v): bool => preg_match(AssetLinks::ANDROID_PACKAGE, $v) === 1);
            $this->rules->strings($target, 'sha256_cert_fingerprints', static fn(string $v): bool => preg_match(AssetLinks::SHA256_FINGERPRINT, $v) === 1);
        } elseif ($namespace !== null) {
            $this->rules->unsupported($target, ParseCode::UnsupportedExtension);
        }
    }

    private function appleDetail(#[SensitiveParameter] JsonValue $detail): void
    {
        $single = $detail->member('appID') !== null;
        if ($single === ($detail->member('appIDs') !== null)) {
            $this->rules->invalid($detail);
        } elseif ($single) {
            $this->rules->text($detail, 'appID');
        } else {
            $this->rules->strings($detail, 'appIDs');
        }
        if ($detail->member('paths') !== null) {
            $this->rules->strings($detail, 'paths', empty: true);
            if (!$single || $detail->member('components') !== null) {
                $this->rules->invalid($detail);
            }
            return;
        }

        $this->components($detail);
    }

    private function components(#[SensitiveParameter] JsonValue $detail): void
    {
        foreach ($this->rules->objects($detail, 'components', true) as $component) {
            foreach (['exclude', 'caseSensitive', 'percentEncoded'] as $key) {
                $this->rules->field($component, $key, JsonKind::Boolean, true);
            }
            foreach (['/', '#', 'comment'] as $key) {
                $this->rules->field($component, $key, JsonKind::String, true);
            }
            $query = $component->member('?');
            if ($query === null || \in_array($query->kind, [JsonKind::Object, JsonKind::String], true)) {
                continue;
            }

            $this->rules->invalid($query);
        }
    }

    private function agentFields(#[SensitiveParameter] JsonValue $root): void
    {
        foreach (['name', 'description', 'version'] as $name) {
            $this->rules->text($root, $name);
        }
        $this->rules->field($root, 'capabilities', JsonKind::Object);
        $this->rules->strings($root, 'defaultInputModes');
        $this->rules->strings($root, 'defaultOutputModes');
        $ids = [];
        foreach ($this->rules->objects($root, 'skills', true) as $skill) {
            $id = $this->rules->text($skill, 'id');
            if ($id !== null) {
                if (isset($ids[$id])) {
                    $this->rules->invalid($skill, ParseCode::DuplicateField);
                }
                $ids[$id] = true;
            }
            $this->rules->text($skill, 'name');
            $this->rules->text($skill, 'description');
            $this->rules->strings($skill, 'tags', empty: true);
        }
    }

    private function relays(#[SensitiveParameter] JsonValue $root, #[SensitiveParameter] string $key): void
    {
        $relays = $this->rules->field($root, 'relays', JsonKind::Object, true);
        foreach ($relays?->children() ?? [] as $entry) {
            if (preg_match($key, (string) $entry->name()) !== 1) {
                $this->rules->invalid($entry);
            }
            $this->rules->stringList($entry, Nostr::validRelay(...), true);
        }
    }
}
