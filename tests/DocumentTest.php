<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\Configuration;
use Alianet\WellKnown\Document\InvalidDocument;
use Alianet\WellKnown\Document\Severity;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Tests\Fixtures\DocumentFixtures;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DocumentTest extends TestCase
{
    private const string FIXTURES = __DIR__ . '/Fixtures/documents/';
    private const string NOW = '2026-11-30T00:00:00Z';

    public function testConfiguredDocumentsRenderExpectedBytes(): void
    {
        $settings = DocumentFixtures::valid();
        self::assertSame([], Configuration::fromArray([])->documents);
        self::assertSame([], Configuration::fromArray(['endpoints' => $settings])->documents);

        foreach ($settings as $id => $fields) {
            $settings[$id] = ['enabled' => true] + $fields;
        }

        $documents = Configuration::fromArray(['endpoints' => $settings])->documents;
        self::assertCount(5, $documents);
        foreach ($documents as $id => $document) {
            $standard = Standard::from($id);
            $now = new DateTimeImmutable(self::NOW);
            self::assertSame([], $standard->validate($document, $now)->issues);
            $rendered = $standard->render($document, $now);
            self::assertSame('/.well-known/' . $id, $standard->path());
            self::assertSame(match ($standard) {
                Standard::Security => 'text/plain; charset=utf-8',
                Standard::MtaSts => 'text/plain; charset=us-ascii',
                default => 'application/json',
            }, $rendered->mediaType);
            self::assertStringEqualsFile(self::FIXTURES . $id . '.expected', $rendered->body);
        }
    }

    /** @param array<string, mixed> $fields */
    #[DataProvider('invalidDocuments')]
    public function testInvalidDocumentCannotRender(Standard $standard, array $fields, string $code, string $path): void
    {
        $document = $standard->provide($fields);
        $now = new DateTimeImmutable(self::NOW);
        $result = $standard->validate($document, $now);
        self::assertFalse($result->isValid());
        self::assertCount(1, $result->issues);
        $issue = $result->issues[0];
        self::assertSame(Severity::Error, $issue->severity);
        self::assertSame($code, $issue->code);
        self::assertSame($path, $issue->path);
        self::assertSame($standard->reference(), $issue->reference);

        try {
            $standard->render($document, $now);
            self::fail('An invalid document rendered successfully.');
        } catch (InvalidDocument $error) {
            self::assertEquals($issue, $error->issue);
        }
    }

    /** @return iterable<string, array{Standard, array<string, mixed>, string, string}> */
    public static function invalidDocuments(): iterable
    {
        return DocumentFixtures::invalid();
    }

    public function testSecurityExpiryRecommendationIsNonBlocking(): void
    {
        $standard = Standard::Security;
        $fields = ['expires' => '2027-11-30T00:00:00Z'] + DocumentFixtures::valid()[$standard->id()];
        $document = $standard->provide($fields);
        $now = new DateTimeImmutable(self::NOW);
        $result = $standard->validate($document, $now);
        self::assertTrue($result->isValid());
        self::assertCount(1, $result->issues);
        self::assertSame('expiry_too_far', $result->issues[0]->code);
        self::assertSame(Severity::Warning, $result->issues[0]->severity);
        self::assertStringContainsString('Expires: 2027-11-30T00:00:00Z', $standard->render($document, $now)->body);
    }

    public function testMtaStsNoneAllowsMissingMxAndZeroAge(): void
    {
        $standard = Standard::MtaSts;
        $document = $standard->provide(['policy_mode' => 'none', 'max_age' => 0]);
        self::assertSame("version: STSv1\r\nmode: none\r\nmax_age: 0\r\n", $standard->render($document)->body);
    }

    public function testMtaStsAcceptsTheMaximumAge(): void
    {
        $standard = Standard::MtaSts;
        $document = $standard->provide(['policy_mode' => 'enforce', 'mx' => ['mx.example.com'], 'max_age' => 31557600]);
        self::assertStringContainsString("max_age: 31557600\r\n", $standard->render($document)->body);
    }

    public function testGpcDateTimeAndSnapshotOfReferencedConfiguration(): void
    {
        $enabled = true;
        $settings = ['gpc' => &$enabled, 'lastUpdate' => '2024-02-29T23:59:59.123+01:00'];
        $document = Standard::Gpc->provide($settings);
        // phpcs:ignore SlevomatCodingStandard.Variables.UnusedVariable.UnusedVariable -- modifies $settings['gpc'] by reference
        $enabled = false;
        self::assertFalse($settings['gpc']);
        self::assertSame(
            "{\"gpc\":true,\"lastUpdate\":\"2024-02-29T23:59:59.123+01:00\"}\n",
            Standard::Gpc->render($document)->body,
        );
        self::assertSame('endpoint_mismatch', Standard::Security->validate($document)->issues[0]->code);
    }

    /** @param array<array-key, mixed> $config */
    #[DataProvider('invalidConfiguration')]
    public function testRejectsInvalidConfiguration(array $config): void
    {
        $this->expectException(InvalidArgumentException::class);
        Configuration::fromArray($config);
    }

    /** @return iterable<string, array{array<array-key, mixed>}> */
    public static function invalidConfiguration(): iterable
    {
        yield 'non-boolean opt-in' => [['endpoints' => ['gpc.json' => ['enabled' => 'true']]]];
        yield 'unsupported mode' => [['endpoints' => ['gpc.json' => ['mode' => 'dynamic']]]];
        yield 'dynamic-only WebFinger' => [['endpoints' => ['webfinger' => ['enabled' => true, 'mode' => 'static']]]];
        yield 'null endpoint map' => [['endpoints' => null]];
        yield 'unknown root key' => [['endpoint' => []]];
    }
}
