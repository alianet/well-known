<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

/** @internal */
final class TorRelay
{
    public static function fingerprints(Fields $fields): string
    {
        $fields->only('fingerprints');
        $values = $fields->strings('fingerprints', '/^[a-fA-F0-9]{40}\z/');

        return self::lines($fields, 'fingerprints', array_map('strtoupper', $values));
    }

    public static function publicKeys(Fields $fields): string
    {
        $fields->only('publicKeys');
        // The last Base64 digit encodes four bits and two zero pad bits.
        $values = $fields->strings('publicKeys', '~^[a-zA-Z0-9+/]{42}[AEIMQUYcgkosw048]\z~');

        return self::lines($fields, 'publicKeys', $values);
    }

    /** @param list<string> $values */
    private static function lines(Fields $fields, string $key, array $values): string
    {
        $seen = [];
        foreach ($values as $index => $value) {
            if (isset($seen[$value])) {
                $fields->fail("$key.$index", 'duplicate_identifier', 'Each relay identifier must occur only once.');
            }

            $seen[$value] = true;
        }

        return implode("\n", $values) . "\n";
    }
}
