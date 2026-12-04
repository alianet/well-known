<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

/** @internal */
final class AppleAssociation
{
    private const string APP_ID = '/^[A-Z0-9]{10}\.[a-z0-9-]+(?:\.[a-z0-9-]+)+$/iD';

    /** @return array<string, mixed> */
    public static function data(Fields $fields): array
    {
        $fields->only('applinks', 'webcredentials', 'appclips');
        $data = [];
        if ($fields->has('applinks')) {
            $appLinks = $fields->object('applinks');
            $appLinks->only('details', 'defaults');
            $details = [];
            foreach ($appLinks->list('details') as $index => $value) {
                $detail = $appLinks->record($value, "details.$index");
                $detail->only('appID', 'appIDs', 'components', 'defaults');
                if ($detail->has('appID') && $detail->has('appIDs')) {
                    $detail->fail('appIDs', 'conflicting_fields', 'Specify either appID or appIDs.');
                }

                $entry = $detail->has('appID')
                    ? ['appID' => $detail->string('appID', self::APP_ID)]
                    : ['appIDs' => $detail->strings('appIDs', self::APP_ID)];
                $entry['components'] = self::components($detail);
                $details[] = self::withDefaults($detail, $entry);
            }

            $data['applinks'] = self::withDefaults($appLinks, ['details' => $details]);
        }

        foreach (['webcredentials', 'appclips'] as $name) {
            if (!$fields->has($name)) {
                continue;
            }

            $service = $fields->object($name);
            $service->only('apps');
            $data[$name] = ['apps' => $service->strings('apps', self::APP_ID)];
        }

        if ($data === []) {
            $fields->fail('', 'service_required', 'At least one associated domains service is required.');
        }

        return $data;
    }

    /** @return non-empty-list<array<string, mixed>> */
    private static function components(Fields $detail): array
    {
        $components = [];
        foreach ($detail->list('components') as $index => $value) {
            $components[] = self::matcher(
                fields: $detail->record($value, "components.$index"),
                requirePattern: true
            );
        }

        return $components;
    }

    /**
     * @param array<string, mixed> $entry
     * @return array<string, mixed>
     */
    private static function withDefaults(Fields $fields, array $entry): array
    {
        if ($fields->has('defaults')) {
            $entry['defaults'] = self::matcher(
                fields: $fields->object('defaults'),
                requirePattern: false
            );
        }

        return $entry;
    }

    /** @return array<string, mixed> */
    private static function matcher(Fields $fields, bool $requirePattern): array
    {
        $fields->only('/', '?', '#', 'exclude', 'comment', 'caseSensitive', 'percentEncoded');
        $entry = [];
        foreach (['/', '#'] as $key) {
            if (!$fields->has($key)) {
                continue;
            }

            $entry[$key] = $fields->string($key);
        }

        if ($fields->has('?')) {
            $entry['?'] = $fields->isString(key: '?')
                ? $fields->string(key: '?')
                : $fields->stringMap(key: '?');
        }

        if ($requirePattern && $entry === []) {
            $fields->fail('', 'matcher_required', 'Expected a path, query, or fragment matcher.');
        }

        return $entry + self::matcherOptions($fields);
    }

    /** @return array<string, mixed> */
    private static function matcherOptions(Fields $fields): array
    {
        $entry = [];
        if ($fields->has('exclude')) {
            $entry['exclude'] = $fields->bool('exclude');
        }

        if ($fields->has('comment')) {
            $entry['comment'] = $fields->string('comment');
        }

        foreach (['caseSensitive', 'percentEncoded'] as $key) {
            if (!$fields->has($key)) {
                continue;
            }

            $entry[$key] = $fields->bool($key);
        }

        return $entry;
    }
}
