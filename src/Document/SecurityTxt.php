<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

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

        $lines = DisclosureFields::lines($fields, $now, $profile, Standard::Security, [
            'acknowledgments' => 'Acknowledgments',
            'canonical' => 'Canonical',
            'encryption' => 'Encryption',
            'hiring' => 'Hiring',
            'policy' => 'Policy',
        ]);

        return DocumentEncoder::lines($fields, $lines);
    }
}
