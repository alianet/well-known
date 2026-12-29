<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Wire;

use Alianet\WellKnown\Wire\Model\JsonKind;
use Alianet\WellKnown\Wire\Model\JsonValue;

/** @internal Discovery and independently supplied schema documents. */
final readonly class NodeInfoProfile
{
    private const string PREFIX = 'http://nodeinfo.diaspora.software/ns/schema/';
    private const array VERSIONS = ['1.0', '1.1', '2.0', '2.1'];

    public function __construct(private JsonProfile $rules) {}

    public function check(JsonValue $root): void
    {
        if ($root->member('version') === null || ($root->member('links') !== null && $root->member('software') === null)) {
            $this->discovery($root);
            return;
        }

        $version = $this->rules->text($root, 'version');
        if ($version === null) {
            return;
        }
        if (!\in_array($version, self::VERSIONS, true)) {
            $this->rules->unsupported($root);
            return;
        }

        $this->payload($root, $version);
    }

    private function payload(JsonValue $root, string $version): void
    {
        $software = $this->rules->field($root, 'software', JsonKind::Object);
        if ($software !== null) {
            $this->rules->text($software, 'name', static fn(string $name): bool => match ($version) {
                '1.0' => \in_array($name, ['diaspora', 'friendica', 'redmatrix'], true),
                '1.1' => \in_array($name, ['diaspora', 'friendica', 'hubzilla', 'redmatrix'], true),
                default => preg_match('/^[a-z0-9-]+$/D', $name) === 1,
            });
            $this->rules->text($software, 'version');
            if ($version === '2.1') {
                $this->rules->text($software, 'repository', optional: true);
                $this->rules->text($software, 'homepage', optional: true);
            }
        }
        if (str_starts_with($version, '1.')) {
            $this->directions($root, 'protocols', false);
        } else {
            $this->rules->strings($root, 'protocols');
        }
        $this->directions($root, 'services', true);
        $this->rules->field($root, 'openRegistrations', JsonKind::Boolean);
        $this->rules->field($root, 'metadata', JsonKind::Object);
        $this->usage($root);
    }

    private function discovery(JsonValue $root): void
    {
        $supported = false;
        $future = null;
        foreach ($this->rules->objects($root, 'links') as $link) {
            $rel = $this->rules->text($link, 'rel');
            if ($rel === null || !str_starts_with($rel, self::PREFIX)) {
                continue;
            }
            $version = substr($rel, \strlen(self::PREFIX));
            if (!\in_array($version, self::VERSIONS, true)) {
                $future = $link;
                continue;
            }
            $supported = true;
            $this->rules->text($link, 'href', fn(string $v): bool => $this->rules->url($v) && !str_contains($v, '#'));
        }
        if ($supported) {
            return;
        }
        if ($future !== null) {
            $this->rules->unsupported($future);
        } else {
            $this->rules->missing($root, '@nodeinfo-link');
        }
    }

    private function directions(JsonValue $root, string $key, bool $empty): void
    {
        $object = $this->rules->field($root, $key, JsonKind::Object);
        if ($object === null) {
            return;
        }

        $this->rules->strings($object, 'inbound', empty: $empty);
        $this->rules->strings($object, 'outbound', empty: $empty);
    }

    private function usage(JsonValue $root): void
    {
        $usage = $this->rules->field($root, 'usage', JsonKind::Object);
        if ($usage === null) {
            return;
        }
        $this->counts($usage, ['localPosts', 'localComments']);
        $users = $this->rules->field($usage, 'users', JsonKind::Object);
        if ($users === null) {
            return;
        }

        $this->counts($users, ['total', 'activeHalfyear', 'activeMonth']);
    }

    /** @param list<string> $keys */
    private function counts(JsonValue $object, array $keys): void
    {
        foreach ($keys as $key) {
            $node = $this->rules->field($object, $key, JsonKind::Number, true);
            if ($node === null || preg_match('/^[0-9]+$/D', (string) $node->scalar()) === 1) {
                continue;
            }

            $this->rules->invalid($node);
        }
    }
}
