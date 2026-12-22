<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Registry;

use InvalidArgumentException;
use RuntimeException;

final readonly class Registry
{
    /**
     * @var array<string, Entry>
     */
    private array $entries;

    /**
     * @param iterable<Entry> $entries
     * @param array<string, string> $removals
     */
    private function __construct(iterable $entries, private array $removals = [])
    {
        $index = [];
        foreach ($entries as $entry) {
            $key = '/' . $entry->suffix;
            if (isset($index[$key])) {
                throw new InvalidArgumentException('Duplicate registry suffix: ' . $entry->suffix);
            }

            $index[$key] = $entry;
        }

        ksort($index, \SORT_STRING);
        $this->entries = $index;
    }

    /** @param iterable<Entry> $extensions */
    public static function default(iterable $extensions = []): self
    {
        $stream = fopen(__DIR__ . '/../../resources/iana/well-known-uris.csv', 'rb');
        if ($stream === false) {
            throw new RuntimeException('Cannot open the bundled IANA snapshot.');
        }

        try {
            $archive = fopen(__DIR__ . '/../../resources/iana/removed.csv', 'rb');
            if ($archive === false) {
                throw new RuntimeException('Cannot open the local removal archive.');
            }

            try {
                return self::fromSnapshots($stream, $archive, $extensions);
            } finally {
                fclose($archive);
            }
        } finally {
            fclose($stream);
        }
    }

    /**
     * @param resource $stream An open IANA CSV stream positioned at the header.
     * @param iterable<Entry> $extensions Entries without an IANA registration status.
     */
    public static function fromIanaCsv($stream, iterable $extensions = []): self
    {
        [$entries] = IanaCsv::read($stream);
        foreach (self::vendorExtensions() as $extension) {
            $entries[] = $extension;
        }

        foreach ($extensions as $extension) {
            if ($extension->status !== null) {
                throw new InvalidArgumentException('An extension cannot declare an IANA status.');
            }

            $entries[] = $extension;
        }

        return new self($entries);
    }

    /**
     * @param resource $stream Current IANA CSV.
     * @param resource $archive Last known IANA rows with an additional removal date.
     * @param iterable<Entry> $extensions
     */
    public static function fromSnapshots($stream, $archive, iterable $extensions = []): self
    {
        $registry = self::fromIanaCsv($stream, $extensions);
        [$removed, $removals] = IanaCsv::read($archive, true);

        return new self([...$registry->all(), ...$removed], $removals);
    }

    public function removedOn(string $suffix): ?string
    {
        return $this->removals['/' . $suffix] ?? null;
    }

    public function get(string $suffix): ?Entry
    {
        return $this->entries['/' . $suffix] ?? null;
    }

    /** @return list<Entry> */
    public function all(): array
    {
        return array_values($this->entries);
    }

    /** @return list<Entry> */
    public function byCategory(Category $category): array
    {
        return array_values(array_filter(
            $this->entries,
            static fn(Entry $entry): bool => $entry->category === $category,
        ));
    }

    /** @return list<Entry> */
    public function search(string $query): array
    {
        return array_values(array_filter(
            $this->entries,
            static fn(Entry $entry): bool => stripos($entry->suffix, $query) !== false,
        ));
    }

    /** @return list<Entry> */
    private static function vendorExtensions(): array
    {
        return [
            new Entry(
                'apple-app-site-association',
                Category::Identity,
                'https://developer.apple.com/documentation/xcode/supporting-associated-domains',
            ),
            new Entry(
                'apple-developer-domain-association.txt',
                Category::Identity,
                'https://developer.apple.com/help/account/capabilities/configure-sign-in-with-apple-for-the-web',
            ),
            new Entry(
                'apple-developer-merchantid-domain-association',
                Category::Identity,
                'https://developer.apple.com/documentation/applepaywebmerchantregistrationapi/'
                    . 'preparing-merchant-domains-for-verification',
            ),
            new Entry(
                'apple-developer-merchantid-domain-association.txt',
                Category::Identity,
                'https://developer.apple.com/documentation/technotes/tn3103-apple-pay-on-the-web-troubleshooting-guide',
            ),
            new Entry(
                'microsoft-identity-association.json',
                Category::Identity,
                'https://learn.microsoft.com/en-us/entra/identity-platform/howto-configure-publisher-domain',
            ),
            new Entry('atproto-did', Category::Identity, 'https://atproto.com/specs/handle#https-well-known-method'),
        ];
    }
}
