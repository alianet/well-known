<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

/** @internal */
final class MtaSts
{
    public static function encode(Fields $fields): string
    {
        $fields->only('policy_mode', 'max_age', 'mx');
        $mode = $fields->string('policy_mode');
        if (!\in_array($mode, ['enforce', 'testing', 'none'], true)) {
            $fields->fail('policy_mode', 'invalid_mode', 'Expected enforce, testing, or none.');
        }

        $age = $fields->int('max_age');
        if ($age < 0 || $age > 31557600) {
            $fields->fail('max_age', 'invalid_max_age', 'Expected a max_age between 0 and 31557600 seconds.');
        }

        $lines = ['version: STSv1', "mode: $mode"];
        if ($mode !== 'none' || $fields->has('mx')) {
            $label = '[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?';
            foreach ($fields->strings('mx', "/^(?:\\*\\.)?$label(?:\\.$label)*$/iD") as $index => $mx) {
                $host = str_starts_with($mx, '*.') ? substr($mx, 2) : $mx;
                if (\strlen($host) > 253 || filter_var($host, \FILTER_VALIDATE_IP) !== false) {
                    $fields->fail("mx.$index", 'invalid_mx_host', 'Expected an ASCII DNS name or wildcard pattern.');
                }

                $lines[] = 'mx: ' . $mx;
            }
        }

        $lines[] = "max_age: $age";
        return DocumentEncoder::lines($fields, $lines, crlf: true);
    }
}
