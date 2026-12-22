<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

use Alianet\WellKnown\Http\Origin;

/** @internal */
final class HttpOpportunistic
{
    /** @return list<string> */
    public static function origins(Fields $fields): array
    {
        $fields->only('origins');
        $origins = [];
        foreach ($fields->strings('origins') as $index => $value) {
            $origin = Origin::tryFromString($value);
            // RFC 6454 §6.1 requires U-labels. The shared origin parser supports ASCII only.
            if ($origin?->scheme !== 'http' || preg_match('/(?:^|\.)xn--/', $origin->host) === 1) {
                $fields->fail("origins.$index", 'invalid_origin', 'Expected an HTTP origin without a path or IDN.');
            }

            $canonical = $origin->canonical();
            if (isset($origins[$canonical])) {
                $fields->fail("origins.$index", 'duplicate_origin', 'Each HTTP origin must be unique.');
            }
            $origins[$canonical] = $canonical;
        }

        return array_values($origins);
    }

    public static function bind(Fields $fields, PublicationContext $context): void
    {
        $origin = Origin::fromString($context->origin);
        if (\in_array($origin->canonical(), self::origins($fields), true)) {
            return;
        }

        $fields->fail('origins', 'origin_mismatch', 'Include the publication origin in the HTTP origin list.');
    }
}
