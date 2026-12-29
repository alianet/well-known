<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Wire;

use Alianet\WellKnown\Document\Atproto;
use Alianet\WellKnown\Document\Fields;
use Alianet\WellKnown\Document\InvalidDocument;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\UriTemplate;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\EndpointUri;
use Alianet\WellKnown\Http\Origin;
use SensitiveParameter;

/** @internal Consumer grammar, without publication or retrieval checks. */
final class TextSyntax
{
    public static function known(Standard $standard, #[SensitiveParameter] string $name): bool
    {
        $names = match ($standard) {
            Standard::Trust => [
                'member', 'belongto', 'control', 'controlledby', 'vendor', 'customer',
                'social', 'contact', 'disclosure', 'datatrainingallowed',
            ],
            Standard::MtaSts => ['version', 'mode', 'mx', 'max_age'],
            Standard::Probing => ['contact', 'canonical', 'expires', 'preferred-languages', 'description'],
            default => [
                'contact', 'canonical', 'expires', 'preferred-languages',
                'acknowledgments', 'hiring', 'policy', 'encryption',
            ],
        };

        return \in_array($name, $names, true);
    }

    public static function field(
        Standard $standard,
        #[SensitiveParameter]
        string $name,
        #[SensitiveParameter]
        string $value,
        ValidationProfile $profile,
    ): bool {
        if ($standard === Standard::Trust) {
            return self::trust($name, $value);
        }
        if ($standard === Standard::MtaSts) {
            return self::policy($name, $value);
        }

        return match ($name) {
            'expires' => self::timestamp($value),
            'description' => preg_match('/\S/u', $value) === 1 && preg_match('/[\p{Zl}\p{Zp}]/u', $value) === 0,
            'preferred-languages' => self::languages($value),
            default => self::uri($standard, $name, $value, $profile),
        };
    }

    public static function item(Standard $standard, #[SensitiveParameter] string $line, ValidationProfile $profile): bool
    {
        return match ($standard) {
            Standard::TorRelayRsa => preg_match('/^[a-f0-9]{40}$/iD', $line) === 1,
            Standard::TorRelayEd25519 => preg_match('~^[a-zA-Z0-9+/]{42}[AEIMQUYcgkosw048]$~D', $line) === 1,
            Standard::Funding => self::webUrl($line),
            Standard::IcDomains => str_contains($line, '.') && EndpointUri::dnsHost($line),
            Standard::Atproto => Atproto::validIdentifier($line)
                && ($profile !== ValidationProfile::Strict || preg_match('/^did:web:localhost(?:%|$)/', $line) !== 1),
            default => self::template($standard, $line),
        };
    }

    public static function timestamp(#[SensitiveParameter] string $value): bool
    {
        $pattern = '/^(\d{4})-(\d\d)-(\d\d)T(?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d(?:\.\d+)?'
            . '(?:Z|[+-](?:[01]\d|2[0-3]):[0-5]\d)$/iD';

        return preg_match($pattern, $value, $parts) === 1
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }

    private static function uri(Standard $standard, #[SensitiveParameter] string $name, #[SensitiveParameter] string $value, ValidationProfile $profile): bool
    {
        if (preg_match('~^http:~i', $value) === 1) {
            return $name === 'canonical' && $profile !== ValidationProfile::Strict
                && str_ends_with($value, $standard->path())
                && Origin::tryFromString(substr($value, 0, -\strlen($standard->path())))?->scheme === 'http';
        }

        return EndpointUri::hasAbsoluteUriSyntax($value);
    }

    private static function languages(#[SensitiveParameter] string $value): bool
    {
        foreach (explode(',', $value) as $tag) {
            if (!LanguageTag::valid(trim($tag, " \t"))) {
                return false;
            }
        }

        return true;
    }

    private static function trust(#[SensitiveParameter] string $name, #[SensitiveParameter] string $value): bool
    {
        return match ($name) {
            'contact' => trim($value) !== '',
            'datatrainingallowed' => $value === 'yes' || $value === 'no',
            'social' => EndpointUri::hasAbsoluteUriSyntax($value),
            'disclosure' => str_starts_with($value, '/')
                ? !str_starts_with($value, '//') && EndpointUri::hasAbsoluteUriSyntax('https://example.org' . $value)
                : self::webUrl($value),
            default => self::webUrl($value),
        };
    }

    private static function webUrl(#[SensitiveParameter] string $value): bool
    {
        return preg_match('~^https?://~i', $value) === 1 && EndpointUri::hasAbsoluteUriSyntax($value);
    }

    private static function policy(#[SensitiveParameter] string $name, #[SensitiveParameter] string $value): bool
    {
        return match ($name) {
            'version' => $value === 'STSv1',
            'mode' => \in_array($value, ['testing', 'enforce', 'none'], true),
            'max_age' => preg_match('/^[0-9]{1,10}$/D', $value) === 1 && (int) $value <= 31557600,
            default => self::mx(str_starts_with($value, '*.') ? substr($value, 2) : $value),
        };
    }

    private static function mx(#[SensitiveParameter] string $host): bool
    {
        return !str_ends_with($host, '.') && filter_var($host, \FILTER_VALIDATE_DOMAIN, \FILTER_FLAG_HOSTNAME) !== false
            && filter_var($host, \FILTER_VALIDATE_IP) === false;
    }

    private static function template(Standard $standard, #[SensitiveParameter] string $line): bool
    {
        if ($line === '' || str_contains($line, "\t")) {
            return false;
        }
        if ($standard === Standard::ReputeTemplate && preg_match('~^[a-z][a-z0-9+.-]*:~i', $line) !== 1) {
            return false;
        }

        try {
            UriTemplate::validate(new Fields([], 'RFC 6570 §2'), '', $line);
        } catch (InvalidDocument) {
            return false;
        }

        return true;
    }
}
