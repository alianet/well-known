<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

/** @internal */
final class TrafficAdvice
{
    /** @return list<array{user_agent: string, disallow?: bool, fraction?: float|int}> */
    public static function encode(Fields $fields): array
    {
        $fields->only('entries');
        $entries = [];
        $seen = [];
        foreach ($fields->list('entries') as $index => $value) {
            $entry = $fields->record($value, "entries.$index");
            $entry->only('user_agent', 'disallow', 'fraction');
            $agent = $entry->string('user_agent', '/\S/u');
            if (isset($seen[$agent])) {
                $entry->fail('user_agent', 'duplicate_agent', 'Use each agent selector only once.');
            }
            $seen[$agent] = true;
            $rule = ['user_agent' => $agent];
            if ($entry->has('disallow')) {
                $rule['disallow'] = $entry->bool('disallow');
            }
            if ($entry->has('fraction')) {
                if ($rule['disallow'] ?? false) {
                    $entry->fail('fraction', 'conflicting_advice', 'Omit fraction when disallow is true.');
                }
                $fraction = $entry->number('fraction');
                if ($fraction < 0 || $fraction > 1) {
                    $entry->fail('fraction', 'invalid_fraction', 'Expected a number between 0 and 1 inclusive.');
                }
                $rule['fraction'] = $fraction;
            }
            $entries[] = $rule;
        }

        return $entries;
    }
}
