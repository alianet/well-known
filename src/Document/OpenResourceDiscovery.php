<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

use Alianet\WellKnown\Http\EndpointUri;
use Alianet\WellKnown\Http\Origin;

/** @internal */
final class OpenResourceDiscovery
{
    public const string PERSPECTIVE = '/^system-(type|version|instance|independent)$/D';
    public const string ID = '/^[a-z0-9]+(?:\.[a-z0-9]+)*:[a-zA-Z0-9._-]+:v(?:0|[1-9][0-9]*)$/D';

    /** @return array<string, mixed> */
    public static function encode(Fields $fields, ValidationProfile $profile): array
    {
        $fields->only('baseUrl', 'openResourceDiscoveryV1');
        $config = [];
        if ($fields->has('baseUrl')) {
            $base = $fields->string('baseUrl', '~^https?://[^/?#]+(?:/[a-zA-Z0-9._\~-]+)*$~D');
            $origin = self::origin($fields, 'baseUrl', $base);
            if ($profile === ValidationProfile::Strict && preg_match('/^[^:]+[.][^:.]+$/D', $origin->host) !== 1) {
                $fields->fail('baseUrl', 'invalid_base', 'The ORD base URL requires a dotted host.');
            }
            $config['baseUrl'] = $base;
        }

        $v1 = $fields->object('openResourceDiscoveryV1');
        $v1->only('documents');
        $documents = $v1->list('documents');
        foreach ($documents as $index => $value) {
            $document = $v1->record($value, "documents.$index");
            $document->only('url', 'accessStrategies', 'perspective');
            self::url($document);
            if ($document->has('perspective')) {
                $document->string('perspective', self::PERSPECTIVE);
            }
            foreach ($document->list('accessStrategies') as $key => $strategy) {
                self::strategy($document->record($strategy, "accessStrategies.$key"));
            }
        }
        $config['openResourceDiscoveryV1'] = ['documents' => $documents];

        return $config;
    }

    private static function strategy(Fields $fields): void
    {
        $type = $fields->string('type');
        if ($type === 'custom') {
            $fields->only('type', 'customType', 'customDescription');
            if (\strlen($fields->string('customType', self::ID)) > 255) {
                $fields->fail('customType', 'invalid_id', 'Expected at most 255 characters.');
            }
            if ($fields->has('customDescription')) {
                $fields->string('customDescription');
            }

            return;
        }

        $fields->only('type');
        if (\in_array($type, ['open', 'basic-auth'], true)) {
            return;
        }

        $fields->string('type', self::ID);
    }

    private static function url(Fields $fields): void
    {
        $url = $fields->string('url');
        if (preg_match('~^[^/]*:~', $url) === 1) {
            self::origin($fields, 'url', $url);

            return;
        }

        // At the well-known path the provider origin is the implicit base.
        if (!str_starts_with($url, '//') && self::validUri('https://example.invalid/' . $url)) {
            return;
        }

        $fields->fail('url', 'invalid_url', 'Expected a relative path or HTTP(S) document URL.');
    }

    private static function origin(Fields $fields, string $key, string $url): Origin
    {
        $origin = preg_match('~^(https?://[^/?#]+)~D', $url, $parts) === 1 ? Origin::tryFromString($parts[1]) : null;
        if ($origin === null || !self::validUri($url)) {
            $fields->fail($key, 'invalid_url', 'Expected an HTTP(S) URL without credentials, query or fragment.');
        }

        return $origin;
    }

    private static function validUri(string $url): bool
    {
        return EndpointUri::hasAbsoluteUriSyntax($url)
            && preg_match('~^https?://[^/?#]+(?:/[^?#\[\]]*)?$~D', $url) === 1
            && stripos(rawurldecode($url), 'PRIVATE KEY-----') === false;
    }
}
