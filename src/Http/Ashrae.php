<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Http;

use Alianet\WellKnown\Document\Severity;
use Alianet\WellKnown\Document\ValidationIssue;
use Alianet\WellKnown\Document\ValidationProfile;

final class Ashrae
{
    public const string ID = 'ashrae';
    public const string REFERENCE = 'https://bacnet.org/wp-content/uploads/sites/4/2022/08/Add-135-2012am.pdf#page=15';
    public const string NOTICE = 'BACnet/WS requires an external service. The response format is not validated.';

    public static function path(): ServicePath
    {
        return new ServicePath(self::ID);
    }

    public static function originIssue(Origin $origin, ValidationProfile $profile): ?ValidationIssue
    {
        if ($origin->port === ($origin->scheme === 'https' ? 443 : 80)) {
            return null;
        }

        return new ValidationIssue(
            'invalid_origin',
            $profile === ValidationProfile::Strict ? Severity::Error : Severity::Warning,
            '',
            'BACnet/WS discovery requires the default HTTP or HTTPS port.',
            self::REFERENCE,
        );
    }
}
