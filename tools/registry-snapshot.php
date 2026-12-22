<?php

declare(strict_types=1);

use Alianet\WellKnown\Registry\Entry;
use Alianet\WellKnown\Registry\Registry;

require dirname(__DIR__) . '/vendor/autoload.php';

$check = ($argv[1] ?? '') === '--check';
$directory = dirname(__DIR__) . '/resources/iana/';
$provenancePath = $directory . 'provenance.json';
$docsPath = dirname(__DIR__) . '/docs/registry.md';

try {
    if ($argc !== 2 && ($check || $argc !== 3)) {
        throw new RuntimeException('Usage: php tools/registry-snapshot.php --check|YYYY-MM-DD [previous.csv]');
    }

    $existing = json_decode((string) file_get_contents($provenancePath), true, flags: JSON_THROW_ON_ERROR);
    $retrieved = $check ? ($existing['retrievedOn'] ?? '') : $argv[1];
    if (!is_string($retrieved) || !isDate($retrieved)) {
        throw new RuntimeException('Invalid snapshot retrieval date.');
    }

    $csvPath = $directory . 'well-known-uris.csv';
    $xmlPath = $directory . 'well-known-uris.xml';
    $xml = file_get_contents($xmlPath, length: 1_000_001);
    if ($xml === false || strlen($xml) > 1_000_000) {
        throw new RuntimeException('Unreadable or oversized IANA XML.');
    }

    $csvSize = filesize($csvPath);
    if ($csvSize === false || $csvSize > 1_000_000) {
        throw new RuntimeException('Unreadable or oversized IANA CSV.');
    }

    $document = new DOMDocument();
    $document->resolveExternals = false;
    $document->substituteEntities = false;
    if (!$document->loadXML($xml, LIBXML_NONET) || $document->doctype !== null) {
        throw new RuntimeException('Invalid IANA XML or forbidden document type declaration.');
    }

    $xpath = new DOMXPath($document);
    $xpath->registerNamespace('iana', 'http://www.iana.org/assignments');
    $root = '/iana:registry[@id="well-known-uris"]';
    $updated = $xpath->evaluate("string($root/iana:updated)");
    if (!is_string($updated) || !isDate($updated)) {
        throw new RuntimeException('Invalid IANA XML update date.');
    }

    $statuses = [];
    foreach ($xpath->query("$root/iana:registry[@id='well-known-uris-1']/iana:record") as $record) {
        $suffix = $xpath->evaluate('string(iana:value)', $record);
        $status = $xpath->evaluate('string(iana:status)', $record);
        if (isset($statuses[$suffix])) {
            throw new RuntimeException('Duplicate IANA XML suffix: ' . $suffix);
        }

        $statuses[$suffix] = $status;
    }

    $archivePath = $directory . 'removed.csv';
    $current = fopen($csvPath, 'rb');
    $registry = Registry::fromIanaCsv($current);
    rewind($current);
    $archive = fopen($archivePath, 'rb');
    $entries = $registry->all();
    $csvStatuses = [];
    foreach ($entries as $entry) {
        if ($entry->status !== null) {
            $csvStatuses[$entry->suffix] = $entry->status->value;
        }
    }

    ksort($statuses, SORT_STRING);
    if ($csvStatuses !== $statuses) {
        throw new RuntimeException('IANA CSV and XML suffixes or statuses differ.');
    }

    $archiveContents = file_get_contents($archivePath);
    if (!$check && hash_file('sha256', $csvPath) !== $existing['sources']['well-known-uris.csv']['sha256']) {
        $previous = $argv[2] ?? '';
        if (!is_file($previous) || hash_file('sha256', $previous) !== $existing['sources']['well-known-uris.csv']['sha256']) {
            throw new RuntimeException('Supply the previous CSV matching the checked-in provenance.');
        }

        $old = Registry::fromSnapshots(fopen($previous, 'rb'), $archive);
        $archive = fopen('php://temp', 'w+b');
        fputcsv($archive, fgetcsv(fopen($archivePath, 'rb'), escape: ''), escape: '');
        foreach ($old->all() as $entry) {
            if ($entry->status === null || $registry->get($entry->suffix) !== null) {
                continue;
            }

            fputcsv($archive, [
                $entry->suffix, $entry->reference, $entry->status->value, $entry->controller,
                $entry->relatedInformation, $entry->dateRegistered, $entry->dateModified,
                $old->removedOn($entry->suffix) ?? $retrieved,
            ], escape: '');
            printf("Review retained registration %s.\n", $entry->suffix);
        }

        rewind($archive);
        $archiveContents = stream_get_contents($archive);
        rewind($archive);
    }

    $combined = Registry::fromSnapshots($current, $archive);
    fclose($current);
    fclose($archive);
    $source = 'https://www.iana.org/assignments/well-known-uris/';
    $provenance = [
        'registry' => $source,
        'updatedOn' => $updated,
        'retrievedOn' => $retrieved,
        'recordCount' => count($statuses),
        'sources' => [
            'well-known-uris.csv' => ['url' => $source . 'well-known-uris-1.csv', 'sha256' => hash_file('sha256', $csvPath)],
            'well-known-uris.xml' => ['url' => $source . 'well-known-uris.xml', 'sha256' => hash('sha256', $xml)],
        ],
    ];

    $docs = "# Well-Known URI catalog\n\n"
        . "<!-- Generated by tools/registry-snapshot.php. -->\n\n"
        . "IANA snapshot updated **$updated** with **" . count($statuses) . "** registrations. "
        . "[Source registry]($source) · [Snapshot provenance](../resources/iana/provenance.json)\n\n"
        . "The L0 column describes catalog metadata. Categories are assigned by this library. "
        . "An empty IANA status marks a vendor extension. "
        . "See [document support](documents.md) for publication capabilities. "
        . "See the [discovery implementation matrix](standards/discovery.md#implementation-and-requirements-matrix) for supported profiles. "
        . "See [HTTP discovery](http.md#requirements-and-supported-profiles) for dynamic and redirect capabilities.\n\n"
        . "| Suffix | IANA status | Category | Support | Reference |\n"
        . "| --- | --- | --- | --- | --- |\n";
    foreach ($entries as $entry) {
        $docs .= '| ' . cell($entry->suffix) . ' | ' . ($entry->status?->value ?? '')
            . ' | ' . $entry->category->value . ' | ' . Entry::SUPPORT_LEVEL . ' | ' . cell($entry->reference) . " |\n";
    }

    foreach ($combined->all() as $entry) {
        $removed = $combined->removedOn($entry->suffix);
        if ($removed !== null) {
            $docs .= "\nRetained " . cell($entry->suffix) . " (removal observed $removed).\n";
        }
    }

    $outputs = [
        $archivePath => $archiveContents,
        $provenancePath => json_encode(
            $provenance,
            JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES,
        ) . "\n",
        $docsPath => $docs,
    ];
    foreach ($outputs as $path => $content) {
        if ($check && file_get_contents($path) !== $content) {
            throw new RuntimeException('Stale generated file: ' . basename($path));
        }

        if (!$check && file_put_contents($path, $content) !== strlen($content)) {
            throw new RuntimeException('Cannot write ' . basename($path));
        }
    }

    printf("Verified %d IANA suffixes and statuses against XML.\n", count($statuses));
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage() . "\n");
    exit(1);
}

function isDate(string $value): bool
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

    return $date !== false && $date->format('Y-m-d') === $value;
}

function cell(string $value): string
{
    if ($value === '') {
        return '';
    }

    $escaped = htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    return '<code>' . str_replace(["\r", "\n", '|', '`'], ['', ' ', '&#124;', '&#96;'], $escaped) . '</code>';
}
