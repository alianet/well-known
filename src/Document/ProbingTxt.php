<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

use DateTimeImmutable;

/** @internal */
final class ProbingTxt
{
    public static function encode(Fields $fields, ValidationProfile $profile, ?DateTimeImmutable $now): string
    {
        $fields->only('contact', 'expires', 'canonical', 'preferred_languages', 'description');
        $lines = DisclosureFields::lines(
            $fields,
            $now ?? new DateTimeImmutable(),
            $profile,
            Standard::Probing,
            ['canonical' => 'Canonical'],
        );
        if ($fields->has('description')) {
            $description = $fields->string('description');
            if (preg_match('/[\p{Zl}\p{Zp}]|\A\s*\z/u', $description) !== 0) {
                $fields->fail('description', 'invalid_line', 'Expected a single nonblank line.');
            }
            $lines[] = 'Description: ' . $description;
        }

        return DocumentEncoder::lines($fields, $lines);
    }
}
