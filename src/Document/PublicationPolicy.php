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
        Route::WebFinger->value => 'RFC 7033 requires HTTPS at the WebFinger discovery origin.',
        Route::CalDav->value => 'The strict CalDAV publication policy requires HTTPS at the discovery origin.',
        Route::CardDav->value => 'The strict CardDAV publication policy requires HTTPS at the discovery origin.',
        Route::ChangePassword->value => 'The strict change-password publication policy requires HTTPS.',
    ];

    public static function issue(Standard|Route $endpoint, Origin $origin, ValidationProfile $profile): ?ValidationIssue
    {
        if ($endpoint instanceof Route) {
            $endpoint = Standard::tryFrom($endpoint->value) ?? $endpoint;
        }

        if ($endpoint instanceof Standard) {
            return self::documentIssue(Definitions::get($endpoint), $origin, $profile);
        }

        if ($origin->scheme === 'https') {
            return null;
        }

        return new ValidationIssue(
            'invalid_origin',
            $profile === ValidationProfile::Strict ? Severity::Error : Severity::Warning,
            '',
            self::HTTPS_REQUIREMENTS[$endpoint->value] ?? throw new LogicException('Missing endpoint publication policy.'),
            self::reference($endpoint),
        );
    }

    private static function documentIssue(
        StandardDefinition $definition,
        Origin $origin,
        ValidationProfile $profile,
    ): ?ValidationIssue {
        $strict = $profile === ValidationProfile::Strict;
        if ($definition->originRule === OriginRule::DidWeb && !$origin->isDnsHost()) {
            $strict = true;
            $requirement = 'did:web prohibits IP literals in the discovery authority.';
        } elseif ($definition->originRule->accepts($origin)) {
            return null;
        } else {
            $requirement = $definition->originMessage ?? throw new LogicException('Missing endpoint publication policy.');
        }

        return new ValidationIssue(
            'invalid_origin',
            $strict ? Severity::Error : Severity::Warning,
            '',
            $requirement,
            $definition->originReference ?? $definition->reference,
        );
    }

    private static function reference(Route $endpoint): string
    {
        return match ($endpoint) {
            Route::CalDav, Route::CardDav => 'https://www.rfc-editor.org/rfc/rfc6764.html#section-5',
            Route::WebFinger => 'https://www.rfc-editor.org/rfc/rfc7033.html#section-4.2',
            Route::ChangePassword => 'https://www.w3.org/TR/2024/WD-change-password-url-20240603/#semantics',
            default => throw new LogicException('Missing endpoint publication reference.'),
        };
    }
}
