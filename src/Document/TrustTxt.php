<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

use Alianet\WellKnown\Http\EndpointUri;
use Alianet\WellKnown\Http\Origin;

/** @internal */
final class TrustTxt
{
    public static function encode(Fields $fields): string
    {
        $fields->only('records');
        $records = $fields->strings('records');
        $seen = [];
        foreach ($records as $index => $line) {
            [$name, $value] = explode('=', $line, 2) + [1 => ''];
            self::validateValue($fields, $index, $name, $value);
            if (isset($seen[$name]) && \in_array($name, ['controlledby', 'datatrainingallowed'], true)) {
                $fields->fail("records.$index", 'duplicate_variable', 'This declaration may occur only once.');
            }
            $seen[$name] = true;
        }

        return DocumentEncoder::lines($fields, $records);
    }

    public static function bind(Fields $fields, PublicationContext $context): void
    {
        foreach ($fields->strings('records') as $index => $line) {
            if (!str_starts_with($line, 'disclosure=') || str_starts_with($line, 'disclosure=/')) {
                continue;
            }

            $origin = self::webOrigin(substr($line, \strlen('disclosure=')));
            if ($origin?->key() === Origin::fromString($context->origin)->key()) {
                continue;
            }

            $fields->fail("records.$index", 'invalid_origin', 'Disclosure must be on the publishing origin.');
        }
    }

    private static function validateValue(Fields $fields, int $index, string $name, string $value): void
    {
        $valid = match ($name) {
            'member', 'belongto', 'control', 'controlledby', 'vendor', 'customer' => self::webOrigin($value) !== null,
            'social' => self::social($value),
            'disclosure' => self::disclosure($value),
            'contact' => self::contact($value),
            'datatrainingallowed' => \in_array($value, ['yes', 'no'], true),
            default => $fields->fail("records.$index", 'unknown_variable', 'Unknown trust.txt variable.'),
        };
        if ($valid) {
            return;
        }

        $fields->fail("records.$index", 'invalid_value', 'Invalid trust.txt declaration value.');
    }

    private static function contact(string $value): bool
    {
        return preg_match('/\S/u', $value) === 1 && preg_match('/[\p{Zl}\p{Zp}]/u', $value) === 0
            && preg_match('~[a-z][a-z0-9+.-]*://[^/?#\s]*@~i', $value) === 0;
    }

    private static function disclosure(string $value): bool
    {
        if (str_starts_with($value, '/')) {
            return !str_starts_with($value, '//') && EndpointUri::hasAbsoluteUriSyntax('https://example.org' . $value);
        }

        return self::webOrigin($value) !== null && parse_url($value, \PHP_URL_PATH) !== null;
    }

    private static function social(string $value): bool
    {
        if (preg_match('~^https?:~i', $value) === 1) {
            return self::webOrigin($value) !== null;
        }

        return EndpointUri::hasAbsoluteUriSyntax($value)
            && preg_match('~^(?:acct:[^@/?#]+@[^@/?#]+|did:[a-z0-9]+:.+|at://[^/?#]+.*)\z~i', $value) === 1
            && parse_url($value, \PHP_URL_USER) === null;
    }

    private static function webOrigin(string $value): ?Origin
    {
        if (!EndpointUri::hasAbsoluteUriSyntax($value) || preg_match('~^https?://[^/?#]+~i', $value, $match) !== 1) {
            return null;
        }

        return Origin::tryFromString($match[0]);
    }
}
