<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

use Alianet\WellKnown\Http\Origin;
use DateTimeImmutable;

/** @internal */
final class SecurityTxt
{
    public static function encode(Fields $fields, DateTimeImmutable $now, ValidationProfile $profile): string
    {
        $fields->only(
            'contact',
            'expires',
            'acknowledgments',
            'canonical',
            'encryption',
            'hiring',
            'policy',
            'preferred_languages',
        );

        $lines = self::uris($fields, 'contact', 'Contact');
        $expires = $fields->date('expires');
        $lines[] = 'Expires: ' . $fields->string('expires');
        $optional = [
            'acknowledgments' => 'Acknowledgments',
            'canonical' => 'Canonical',
            'encryption' => 'Encryption',
            'hiring' => 'Hiring',
            'policy' => 'Policy',
        ];
        foreach ($optional as $key => $label) {
            if (!$fields->has($key)) {
                continue;
            }

            array_push($lines, ...self::uris(
                $fields,
                $key,
                $label,
                allowPreviewCanonical: $key === 'canonical' && $profile !== ValidationProfile::Strict,
            ));
        }

        if ($fields->has('preferred_languages')) {
            $languages = $fields->strings('preferred_languages', '/^[a-z]{2,3}(?:-[a-z]{2}|-[0-9]{3})?$/iD');
            $lines[] = 'Preferred-Languages: ' . implode(', ', $languages);
        }

        if ($expires <= $now) {
            $fields->fail('expires', 'expired', 'The disclosure document has expired.');
        }

        if ($expires >= $now->modify('+1 year')) {
            $fields->warn('expires', 'expiry_too_far', 'The recommended expiration is less than one year away.');
        }

        return DocumentEncoder::lines($fields, $lines);
    }

    /** @return non-empty-list<string> */
    private static function uris(
        Fields $fields,
        string $key,
        string $label,
        bool $allowPreviewCanonical = false,
    ): array {
        $lines = [];
        foreach ($fields->strings($key) as $index => $uri) {
            $uriCharacter = '[a-z0-9!$&\'()*+,;=._%\x7e:@-]';
            $isHttps = str_starts_with($uri, 'https://')
                && filter_var($uri, \FILTER_VALIDATE_URL) !== false
                && parse_url($uri, \PHP_URL_USER) === null
                && parse_url($uri, \PHP_URL_PASS) === null
                && preg_match('~[%](?![0-9a-f]{2})|%(?:0[0-9a-f]|1[0-9a-f]|7f)~i', $uri) === 0
                && preg_match(
                    "~^https://[a-z0-9.:\[\]-]+(?:/(?:$uriCharacter|/)*)?"
                        . "(?:\?(?:$uriCharacter|[/?])*)?(?:#(?:$uriCharacter|[/?])*)?$~iD",
                    $uri,
                ) === 1;
            $isContact = $key === 'contact' && self::nonWebContact($uri);
            $suffix = Standard::Security->path();
            $isPreviewCanonical = $allowPreviewCanonical && str_ends_with($uri, $suffix)
                && Origin::tryFromString(substr($uri, 0, -\strlen($suffix)))?->scheme === 'http';
            if (!$isHttps && !$isContact && !$isPreviewCanonical) {
                $fields->fail("$key.$index", 'invalid_uri', 'Expected a supported URI for this security.txt field.');
            }
            if ($isPreviewCanonical) {
                $fields->warn("$key.$index", 'non_https_canonical', 'HTTP Canonical URIs are for local preview only.');
            }

            $lines[] = "$label: $uri";
        }

        return $lines;
    }

    private static function nonWebContact(string $uri): bool
    {
        if (preg_match('/\Atel:\+[0-9().-]*[0-9][0-9().-]*(?:;ext=[0-9]+)?\z/i', $uri) === 1) {
            return true;
        }

        if (preg_match('/\Amailto:((?:[a-z0-9.!+_-]|%[0-9a-f]{2})+)@([a-z0-9.-]+)\z/i', $uri, $parts) !== 1) {
            return false;
        }

        $local = rawurldecode($parts[1]);

        return preg_match('/\A[a-z0-9.!+_-]+\z/i', $local) === 1
            && filter_var($local . '@' . $parts[2], \FILTER_VALIDATE_EMAIL) !== false;
    }
}
