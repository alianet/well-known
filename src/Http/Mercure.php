<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

use Alianet\WellKnown\Document\Severity;
use Alianet\WellKnown\Document\ValidationIssue;
use Alianet\WellKnown\Document\ValidationProfile;

final class Mercure
{
    public const string ID = 'mercure';
    public const string REFERENCE = 'https://mercure.rocks/spec';
    public const string MEDIA_TYPE = 'text/event-stream';
    public const string NOTICE = 'Mercure requires an external hub for long-lived GET subscriptions ('
        . self::MEDIA_TYPE . ') and POST publications (application/x-www-form-urlencoded with topic).';

    /** @return list<ServicePath> */
    public static function paths(): array
    {
        return [new ServicePath(self::ID)];
    }

    public static function originIssue(Origin $origin, ValidationProfile $profile): ?ValidationIssue
    {
        return $origin->scheme === 'https' ? null : new ValidationIssue(
            'invalid_origin',
            $profile === ValidationProfile::Strict ? Severity::Error : Severity::Warning,
            '',
            'Strict Mercure delegation requires HTTPS.',
            self::REFERENCE,
        );
    }
}
