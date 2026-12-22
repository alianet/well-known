<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Capability\DocumentMetadata;
use Alianet\WellKnown\Document\DocumentEncoder;
use Alianet\WellKnown\Document\Fields;
use Alianet\WellKnown\Document\InvalidDocument;
use Alianet\WellKnown\Document\OriginRule;
use Alianet\WellKnown\Document\RenderedDocument;
use Alianet\WellKnown\Document\SizeLimit;
use Alianet\WellKnown\Document\StandardDefinition;
use Alianet\WellKnown\Document\ValidationProfile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StandardDefinitionTest extends TestCase
{
    public function testTextLinesPreserveOrderAndUseOneTerminatorPerLine(): void
    {
        $fields = new Fields([], 'test');
        self::assertSame("Ł\n\nB\n", DocumentEncoder::lines($fields, ['Ł', '', 'B']));
        self::assertSame("A\r\nB\r\n", DocumentEncoder::lines($fields, ['A', 'B'], crlf: true));
        $this->expectException(InvalidDocument::class);
        DocumentEncoder::lines($fields, ["A\r\nB"]);
    }

    public function testFilePreservesBytesAtLimitInEveryProfile(): void
    {
        $definition = new StandardDefinition(
            'test',
            new DocumentMetadata('test', 'raw'),
            static fn(Fields $fields): RenderedDocument => DocumentEncoder::file($fields, ['text/plain', 'text/csv'], new SizeLimit(4)),
            OriginRule::Any,
            null,
            mediaType: 'text/plain',
        );
        foreach (ValidationProfile::cases() as $profile) {
            $fields = new Fields(['content' => "Ł\r\n", 'mediaType' => 'text/plain'], 'test');
            $file = $definition->encode($fields, null, $profile);
            self::assertSame('text/plain', $file->mediaType);
            self::assertSame("Ł\r\n", $file->body);
        }

        $this->expectException(InvalidDocument::class);
        $definition->encode(
            new Fields(['content' => 'a,b', 'mediaType' => 'text/csv'], 'test'),
            null,
            ValidationProfile::Testing,
        );
    }

    #[DataProvider('invalidFiles')]
    public function testFileRejectsUnsafeInputWithoutEchoingIt(string $type, string $body, string $code): void
    {
        $fields = new Fields(['content' => $body, 'mediaType' => $type], 'test');
        try {
            DocumentEncoder::file($fields, ['text/plain', 'bad type'], new SizeLimit(32));
            self::fail('Unexpected file acceptance.');
        } catch (InvalidDocument $error) {
            self::assertSame($code, $error->issue->code);
            self::assertStringNotContainsString($body, $error->getMessage());
        }
    }

    /** @return iterable<array{string, string, string}> */
    public static function invalidFiles(): iterable
    {
        yield ['text/html', 'secret', 'invalid_media_type'];
        yield ['bad type', 'secret', 'invalid_media_type'];
        yield ["text/plain\r\nX: injected", 'secret', 'string_required'];
        yield ['text/plain', "secret\0", 'invalid_content'];
        yield ['text/plain', '-----BEGIN PRIVATE KEY-----', 'invalid_content'];
        yield ['text/plain', str_repeat('Ł', 16) . 'x', 'document_too_large'];
    }

    public function testJsonLimitIncludesTrailingNewline(): void
    {
        $definition = new StandardDefinition(
            'test',
            new DocumentMetadata('test', 'basic'),
            static fn(Fields $fields): array => [$fields->string('value')],
            OriginRule::Any,
            null,
            limit: new SizeLimit(6),
        );
        $profile = ValidationProfile::Development;
        $result = $definition->encode(new Fields(['value' => 'x'], 'test'), null, $profile);
        self::assertSame("[\"x\"]\n", $result->body);
        $this->expectException(InvalidDocument::class);
        $definition->encode(new Fields(['value' => 'Ł'], 'test'), null, $profile);
    }
}
