<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Wire;

use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Wire\Model\JsonKind;
use Alianet\WellKnown\Wire\Model\JsonValue;
use SensitiveParameter;

enum IdentityMatch
{
    case Unchecked;
    case Matched;
    case Mismatched;

    public static function compare(Standard $standard, ?JsonValue $document, #[SensitiveParameter] ?string $expected): self
    {
        $field = self::field($standard);
        $actual = $field === null ? null : $document?->member($field);
        if ($expected === null || $actual?->kind !== JsonKind::String) {
            return self::Unchecked;
        }

        return $actual->scalar() === $expected ? self::Matched : self::Mismatched;
    }

    private static function field(Standard $standard): ?string
    {
        return match ($standard) {
            Standard::OpenId, Standard::JwtVcIssuer, Standard::SsfConfiguration, Standard::Uma2Configuration, Standard::NfvOAuthServer, Standard::OAuthServer => 'issuer',
            Standard::OAuthResource => 'resource',
            Standard::DidWeb => 'id',
            default => null,
        };
    }
}
