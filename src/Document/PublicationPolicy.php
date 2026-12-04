<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

use Alianet\WellKnown\Http\Origin;
use Alianet\WellKnown\Http\Route;
use LogicException;

/** @internal */
final class PublicationPolicy
{
    private const array HTTPS_REQUIREMENTS = [
        Standard::Security->value => 'RFC 9116 requires HTTPS for security.txt discovery.',
        Standard::OAuthServer->value => 'RFC 8414 requires HTTPS at the issuer origin.',
        Standard::OAuthResource->value => 'RFC 9728 requires HTTPS at the protected resource origin.',
        Standard::OpenId->value => 'OpenID Connect Discovery requires HTTPS at the issuer origin.',
        Standard::ApiCatalog->value => 'This protocol requires HTTPS for well-known discovery.',
        Route::WebFinger->value => 'RFC 7033 requires HTTPS at the WebFinger discovery origin.',
        Standard::AgentCard->value => 'A2A recommends HTTPS for well-known discovery. Strict publication requires it.',
        Route::CalDav->value => 'The strict CalDAV publication policy requires HTTPS at the discovery origin.',
        Route::CardDav->value => 'The strict CardDAV publication policy requires HTTPS at the discovery origin.',
        Route::ChangePassword->value => 'The strict change-password publication policy requires HTTPS.',
        Standard::Funding->value => 'The strict funding-manifest-urls publication policy requires HTTPS at the discovery origin.',
        Standard::Gpc->value => 'The strict gpc.json publication policy requires HTTPS at the discovery origin.',
        Standard::Jwks->value => 'The library requires HTTPS for this endpoint in the strict profile.',
        Standard::NodeInfo->value => 'The strict NodeInfo publication policy requires HTTPS at the discovery origin.',
    ];

    public static function issue(Standard|Route $endpoint, Origin $origin, ValidationProfile $profile): ?ValidationIssue
    {
        if ($endpoint instanceof Route) {
            $endpoint = Standard::tryFrom($endpoint->value) ?? $endpoint;
        }

        $requirement = self::requirement($endpoint, $origin);

        if ($requirement === null) {
            return null;
        }

        $strict = $profile === ValidationProfile::Strict || ($endpoint === Standard::DidWeb && !$origin->isDnsHost());

        return new ValidationIssue(
            'invalid_origin',
            $strict ? Severity::Error : Severity::Warning,
            '',
            $requirement,
            self::reference($endpoint),
        );
    }

    private static function requirement(Standard|Route $endpoint, Origin $origin): ?string
    {
        if ($endpoint === Standard::TdmRep) {
            return null;
        }

        $message = self::HTTPS_REQUIREMENTS[$endpoint->value] ?? null;
        if ($message !== null) {
            return $origin->scheme === 'https' ? null : $message;
        }

        return self::hostRequirement($endpoint, $origin);
    }

    private static function hostRequirement(Standard|Route $endpoint, Origin $origin): ?string
    {
        $https = $origin->scheme === 'https';
        return match ($endpoint) {
            Standard::DidWeb => self::didWebRequirement($origin),
            Standard::Atproto => Atproto::productionOrigin($origin)
                ? null : 'AT Protocol requires HTTPS on port 443 at a production handle domain.',
            Standard::AssetLinks => $https && $origin->isQualifiedDnsHost()
                ? null : 'Android App Links requires publication over HTTPS on the app link domain.',
            Standard::Microsoft, Standard::Nostr => self::publicDnsRequirement($endpoint, $origin),
            default => self::defaultHttpsRequirement($endpoint, $origin),
        };
    }

    private static function defaultHttpsRequirement(Standard|Route $endpoint, Origin $origin): ?string
    {
        $message = match ($endpoint) {
            Standard::MtaSts => 'Strict MTA-STS publication requires HTTPS on port 443 at mta-sts.<public-style DNS domain>.',
            Standard::AppleAssociation, Standard::AppleMerchant, Standard::AppleMerchantTxt
                => 'The strict Apple publication policy requires HTTPS on port 443 at a qualified DNS name.',
            Standard::WebAuthn => 'Strict WebAuthn publication requires HTTPS on port 443 at a public-style DNS name for the RP ID.',
            Standard::MatrixClient => 'Matrix client discovery uses HTTPS on port 443.',
            Standard::MatrixServer => 'Matrix federation discovers well-known delegation at a DNS name over HTTPS on port 443.',
            default => throw new LogicException('Missing endpoint publication policy.'),
        };
        $https = $origin->scheme === 'https' && $origin->port === 443;

        return $https && self::validDefaultHttpsHost($endpoint, $origin) ? null : $message;
    }

    private static function validDefaultHttpsHost(Standard|Route $endpoint, Origin $origin): bool
    {
        return match ($endpoint) {
            Standard::MtaSts => str_starts_with($origin->host, 'mta-sts.')
                && substr_count($origin->host, '.') >= 2 && self::hasPublicStyleDnsHost($origin),
            Standard::AppleAssociation, Standard::AppleMerchant, Standard::AppleMerchantTxt => $origin->isQualifiedDnsHost(),
            Standard::WebAuthn => self::hasPublicStyleDnsHost($origin),
            Standard::MatrixServer => $origin->isDnsHost(),
            Standard::MatrixClient => true,
            default => throw new LogicException('Missing endpoint host policy.'),
        };
    }

    private static function publicDnsRequirement(Standard $standard, Origin $origin): ?string
    {
        if ($origin->scheme === 'https' && $origin->port === 443 && self::hasPublicStyleDnsHost($origin)) {
            return null;
        }

        return $standard === Standard::Nostr
            ? 'Strict NIP-05 publication requires HTTPS on port 443 at a public-style DNS name.'
            : 'The strict Microsoft Entra publication policy requires HTTPS on port 443 at a public-style DNS name.';
    }

    private static function hasPublicStyleDnsHost(Origin $origin): bool
    {
        return $origin->isQualifiedDnsHost()
            && preg_match('/\.(?:alt|arpa|example|internal|invalid|local|localhost|onion|test)\z/', $origin->host) === 0;
    }

    private static function didWebRequirement(Origin $origin): ?string
    {
        if (!$origin->isDnsHost()) {
            return 'did:web prohibits IP literals in the discovery authority.';
        }

        return DidWeb::productionOrigin($origin)
            ? null : 'Production did:web discovery requires HTTPS at a fully qualified public DNS name.';
    }

    private static function reference(Standard|Route $endpoint): string
    {
        if ($endpoint === Standard::Security) {
            return 'https://www.rfc-editor.org/rfc/rfc9116.html#section-3';
        }

        if ($endpoint instanceof Standard) {
            return $endpoint->reference();
        }

        return match ($endpoint) {
            Route::CalDav, Route::CardDav => 'https://www.rfc-editor.org/rfc/rfc6764.html#section-5',
            Route::WebFinger => 'https://www.rfc-editor.org/rfc/rfc7033.html#section-4.2',
            Route::ChangePassword => 'https://www.w3.org/TR/2024/WD-change-password-url-20240603/#semantics',
            default => throw new LogicException('Missing endpoint publication reference.'),
        };
    }
}
