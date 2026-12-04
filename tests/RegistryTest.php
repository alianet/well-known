<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Registry\Category;
use Alianet\WellKnown\Registry\Entry;
use Alianet\WellKnown\Registry\Registry;
use Alianet\WellKnown\Registry\Status;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

final class RegistryTest extends TestCase
{
    private const HEADER = 'URI Suffix,Reference,Status,Change Controller,Related Information,'
        . "Date Registered,Date Modified\n";

    public function testBundledCatalogSupportsLookupSearchAndCategoryFilters(): void
    {
        $extension = new Entry('example-extension', Category::Other, '');
        $registry = Registry::default([$extension]);

        self::assertSame(Status::Permanent, $registry->get('security.txt')?->status);
        self::assertSame(Status::Provisional, $registry->get('amphtml')?->status);
        self::assertSame(Status::Deprecated, $registry->get('tpcd')?->status);
        self::assertSame(Status::Obsoleted, $registry->get('mud')?->status);
        self::assertNull($registry->get('Security.txt'));
        self::assertNull($registry->get('missing'));
        self::assertSame($extension, $registry->get('example-extension'));
        self::assertSame(['host-meta', 'host-meta.json'], array_column($registry->search('HOST-META'), 'suffix'));
        self::assertSame(['jmap', 'mta-sts.txt'], array_column($registry->byCategory(Category::Mail), 'suffix'));

        $vendor = $registry->get('atproto-did');
        self::assertInstanceOf(Entry::class, $vendor);
        self::assertNull($vendor->status);
        self::assertSame('https://atproto.com/specs/handle#https-well-known-method', $vendor->reference);
    }

    public function testImportIsDeterministicAndUsesTheCurrentStatusAndRecords(): void
    {
        $old = self::import("zeta,,permanent,,,,\nalpha,,provisional,,,,\n");
        $reordered = self::import("alpha,,provisional,,,,\nzeta,,permanent,,,,\n");
        $updated = self::import("alpha,,permanent,,,,\n");

        self::assertEquals($old->all(), $reordered->all());
        self::assertSame(Status::Provisional, $old->get('alpha')?->status);
        self::assertSame(Status::Permanent, $updated->get('alpha')?->status);
        self::assertNull($updated->get('zeta'));
    }

    public function testImportPreservesMultilineMetadataAndNumericSuffix(): void
    {
        $entry = self::import("42,\"[RFC 123, Section 1]\",permanent,IETF,\"line 1\nline 2\",2020-01-01,\n")->get('42');
        self::assertInstanceOf(Entry::class, $entry);
        self::assertSame('42', $entry->suffix);
        self::assertSame('[RFC 123, Section 1]', $entry->reference);
        self::assertSame('IETF', $entry->controller);
        self::assertSame("line 1\nline 2", $entry->relatedInformation);
        self::assertSame('2020-01-01', $entry->dateRegistered);
        self::assertSame('', $entry->dateModified);
    }

    public function testImportRejectsDuplicateSuffixes(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Duplicate registry suffix: alpha');

        self::import("alpha,,permanent,,,,\nalpha,,provisional,,,,\n");
    }

    public function testIanaCannotSilentlyShadowAVendorExtension(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Duplicate registry suffix: atproto-did');

        self::import("atproto-did,,permanent,,,,\n");
    }

    public function testExtensionCannotShadowIana(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Duplicate registry suffix: security.txt');

        Registry::default([new Entry('security.txt', Category::Other, '')]);
    }

    public function testExtensionCannotClaimAnIanaStatus(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('An extension cannot declare an IANA status.');

        Registry::default([new Entry('extension', Category::Other, '', Status::Permanent)]);
    }

    public function testImportRejectsUnknownStatuses(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('Unknown IANA status for alpha.');

        self::import("alpha,,unknown,,,,\n");
    }

    public function testImportRejectsTruncatedRows(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('Unexpected IANA CSV row.');

        self::import("alpha,,permanent\n");
    }

    public function testImportRejectsEmptyRegistry(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('Empty or unreadable IANA CSV.');

        self::import('');
    }

    public function testEntryRejectsMultipleSegments(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Entry('appspecific/example', Category::Other, '');
    }

    private static function import(string $rows): Registry
    {
        $stream = fopen('php://temp', 'w+b');
        self::assertIsResource($stream);
        fwrite($stream, self::HEADER . $rows);
        rewind($stream);

        try {
            return Registry::fromIanaCsv($stream);
        } finally {
            fclose($stream);
        }
    }
}
