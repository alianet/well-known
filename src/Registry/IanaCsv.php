<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Registry;

use UnexpectedValueException;

/** @internal */
final class IanaCsv
{
    private const HEADER = [
        'URI Suffix',
        'Reference',
        'Status',
        'Change Controller',
        'Related Information',
        'Date Registered',
        'Date Modified',
    ];

    /**
     * @param resource $stream
     * @return list<Entry>
     */
    public static function read($stream): array
    {
        if (fgetcsv($stream, escape: '') !== self::HEADER) {
            throw new UnexpectedValueException('Unexpected IANA CSV header.');
        }

        $entries = [];
        while (($row = fgetcsv($stream, escape: '')) !== false) {
            if (\count($row) !== \count(self::HEADER)) {
                throw new UnexpectedValueException('Unexpected IANA CSV row.');
            }

            [$suffix, $reference, $status, $controller, $related, $registered, $modified] = array_map(
                static fn(?string $value): string => $value ?? '',
                $row,
            );
            $registration = Status::tryFrom($status)
                ?? throw new UnexpectedValueException('Unknown IANA status for ' . $suffix . '.');

            $entries[] = new Entry(
                $suffix,
                Category::forSuffix($suffix),
                $reference,
                $registration,
                $controller,
                $related,
                $registered,
                $modified,
            );
        }

        if ($entries === [] || !feof($stream)) {
            throw new UnexpectedValueException('Empty or unreadable IANA CSV.');
        }

        return $entries;
    }
}
