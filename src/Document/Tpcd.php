<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

use stdClass;

/** @internal */
final class Tpcd
{
    public const array TYPES = ['application/json'];
    private const array PERCENTAGES = ['FirstPartyOptOutPercentage', 'ThirdPartyOptOutPercentage'];

    public static function file(Fields $fields, SizeLimit $limit): RenderedDocument
    {
        $file = DocumentEncoder::file($fields, self::TYPES, $limit);
        $data = JsonObjectFile::decode($fields, $file);
        if (array_intersect([...self::PERCENTAGES, 'SubdomainOptOuts'], array_keys((array) $data)) === []) {
            $fields->fail('content', 'missing_opt_out', 'Supply a party percentage or SubdomainOptOuts.');
        }

        self::percentages($fields, $data);
        if (!property_exists($data, 'SubdomainOptOuts')) {
            return $file;
        }
        if (!\is_array($data->SubdomainOptOuts)) {
            $fields->fail('content', 'invalid_opt_outs', 'SubdomainOptOuts must be an array.');
        }
        foreach ($data->SubdomainOptOuts as $entry) {
            if (!$entry instanceof stdClass) {
                $fields->fail('content', 'invalid_opt_out', 'Each subdomain entry must be an object.');
            }
            if (property_exists($entry, 'Subdomain') && !\is_string($entry->Subdomain)) {
                $fields->fail('content', 'invalid_subdomain', 'Subdomain must be a string.');
            }
            if (property_exists($entry, 'MatchSubdomains') && !\is_bool($entry->MatchSubdomains)) {
                $fields->fail('content', 'invalid_match', 'MatchSubdomains must be a boolean.');
            }
            self::percentages($fields, $entry);
        }

        return $file;
    }

    private static function percentages(Fields $fields, stdClass $data): void
    {
        foreach (self::PERCENTAGES as $name) {
            if (!property_exists($data, $name)) {
                continue;
            }

            $value = $data->{$name};
            if (\in_array($value, [0, 25, 50, 100, 0.0, 25.0, 50.0, 100.0], true)) {
                continue;
            }

            $fields->fail('content', 'invalid_percentage', "$name must be 0, 25, 50 or 100.");
        }
    }
}
