<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

use Alianet\WellKnown\Http\EndpointUri;
use Alianet\WellKnown\Http\Origin;
use SensitiveParameter;

/** @internal */
final class Nostr
{
    public const string PUBLIC_KEY = '/\A[0-9a-f]{64}\z/';

    public const string LOCAL_PART = '/\A[a-z0-9_.-]+\z/';

    /** @return array{names: object, relays?: object} */
    public static function data(#[SensitiveParameter] Fields $fields): array
    {
        $fields->only('names', 'relays');

        // PHP coerces decimal object keys to integers. Cast back to a JSON object,
        // including maps whose only names are "0", "1", and so on.
        $names = $fields->map('names');
        foreach ($names as $name => $key) {
            if (preg_match(self::LOCAL_PART, (string) $name) !== 1) {
                $fields->fail('names', 'invalid_name', 'Expected a lowercase NIP-05 local part.');
            }

            if (\is_string($key) && preg_match(self::PUBLIC_KEY, $key) === 1) {
                continue;
            }

            $fields->fail("names.$name", 'invalid_public_key', 'Expected a lowercase 32-byte hexadecimal public key.');
        }

        $data = ['names' => (object) $names];
        if (!$fields->has('relays')) {
            return $data;
        }

        return $data + ['relays' => self::relays($fields)];
    }

    public static function validRelay(#[SensitiveParameter] string $url): bool
    {
        return EndpointUri::hasAbsoluteUriSyntax($url) && !str_contains($url, '#')
            && preg_match('~\Awss?://([^/?]+)~i', $url, $parts) === 1
            && Origin::tryFromString('https://' . $parts[1]) !== null;
    }

    private static function relays(#[SensitiveParameter] Fields $fields): object
    {
        $relays = $fields->map('relays');
        foreach ($relays as $key => $urls) {
            if (preg_match(self::PUBLIC_KEY, (string) $key) !== 1) {
                $fields->fail('relays', 'invalid_public_key', 'Expected a lowercase 32-byte hexadecimal public key.');
            }

            if (!\is_array($urls) || !array_is_list($urls)) {
                $fields->fail("relays.$key", 'list_required', 'Expected a list of relay URLs.');
            }

            foreach ($urls as $index => $url) {
                if (\is_string($url) && self::validRelay($url)) {
                    continue;
                }

                $fields->fail(
                    "relays.$key.$index",
                    'invalid_relay',
                    'Expected a WebSocket URL without credentials or a fragment.',
                );
            }
        }

        return (object) $relays;
    }
}
