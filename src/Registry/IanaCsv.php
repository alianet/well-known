<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Registry;

use DateTimeImmutable;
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
     * @return array{list<Entry>, array<string, string>}
     */
    public static function read($stream, bool $archive = false): array
    {
        $removals = [];
        $header = $archive ? [...self::HEADER, 'Removed On'] : self::HEADER;
        $columns = \count($header);
        if (fgetcsv($stream, escape: '') !== $header) {
            throw new UnexpectedValueException('Unexpected IANA CSV header.');
        }

        $entries = [];
        while (($row = fgetcsv($stream, escape: '')) !== false) {
            if (\count($row) !== $columns) {
                throw new UnexpectedValueException('Unexpected IANA CSV row.');
            }

            if ($archive) {
                $removals['/' . $row[0]] = self::removalDate((string) array_pop($row));
            }

            $entries[] = self::entry($row);
        }

        if (($entries === [] && !$archive) || !feof($stream)) {
            throw new UnexpectedValueException('Empty or unreadable IANA CSV.');
        }

        return [$entries, $removals];
    }

    /** @param array<int, string|null> $row */
    private static function entry(array $row): Entry
    {
        [$suffix, $reference, $status, $controller, $related, $registered, $modified] = array_map(
            static fn(?string $value): string => $value ?? '',
            $row,
        );
        $registration = Status::tryFrom($status)
            ?? throw new UnexpectedValueException('Unknown IANA status for ' . $suffix . '.');

        return new Entry(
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

    private static function removalDate(string $removed): string
    {
        if (str_contains($removed, "\0")) {
            throw new UnexpectedValueException('Invalid removal date.');
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $removed);
        if ($date === false || $date->format('Y-m-d') !== $removed) {
            throw new UnexpectedValueException('Invalid removal date.');
        }

        return $removed;
    }
}
