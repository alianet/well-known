<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\Severity;
use Alianet\WellKnown\Wire\Diagnostic;
use Alianet\WellKnown\Wire\JsonParser;
use Alianet\WellKnown\Wire\Model\JsonKind;
use Alianet\WellKnown\Wire\Model\JsonValue;
use Alianet\WellKnown\Wire\ParseCode;
use Alianet\WellKnown\Wire\ParseContext;
use Alianet\WellKnown\Wire\ParseLimits;
use Alianet\WellKnown\Wire\ParseOutcome;
use Alianet\WellKnown\Wire\ParseResult;
use Alianet\WellKnown\Wire\WireParser;
use DateTimeImmutable;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\TestCase;

final class WireContractTest extends TestCase
{
    public function testUnknownMembersAndExactTokens(): void
    {
        $input = '{"version":1,"label":"escaped \"quote\"",'
            . "\r\n " . '"extra":{"0":1e999,"object":{},"list":[],"null":null,'
            . '"01":-0.00E+007,"large":12345678901234567890123456789,"bool":false}}';
        $record = $this->parsed(new JsonParser(), $input);
        self::assertSame('escaped "quote"', $record->member('label')?->scalar());
        $extra = $record->member('extra');
        self::assertNotNull($extra);
        self::assertSame(2, $extra->line);
        self::assertSame(strpos($input, '"extra"'), $extra->byteOffset);
        self::assertSame('0', $extra->children()[0]->name());
        self::assertSame(JsonKind::Number, $extra->member('0')?->kind);
        self::assertSame('1e999', $extra->member('0')->scalar());
        self::assertSame('-0.00E+007', $extra->member('01')?->scalar());
        self::assertSame('12345678901234567890123456789', $extra->member('large')?->scalar());
        self::assertFalse($extra->member('bool')?->scalar());
        self::assertSame(JsonKind::Object, $extra->member('object')?->kind);
        self::assertSame(JsonKind::Array, $extra->member('list')?->kind);
        self::assertSame([], $extra->member('list')->children());
        self::assertSame(JsonKind::Null, $extra->member('null')?->kind);
        self::assertNull($extra->member('absent'));
    }

    public function testIdentityIsLocalAndNeverNormalized(): void
    {
        $root = $this->parsed(new JsonParser(), '[{"a":1},{"a":2},{"é":true,"e\u0301":"\uD834\uDD1E","\u0000":0}]');
        self::assertSame('𝄞', $root->children()[2]->member("e\u{301}")?->scalar());
        self::assertSame('0', $root->children()[2]->member("\0")?->scalar());
        self::assertSame(JsonKind::Null, $this->parsed(new JsonParser(), 'null')->kind);
    }

    public function testIndependentIssuesAreCollectedWithoutNamesOrValues(): void
    {
        $input = "\xEF\xBB\xBF" . '{"marker":1,' . "\r\n" . '"marker":"marker",'
            . "\r" . '"ext":[{"a":1,"\u0061":2},01,"\ud800"],' . "\n" . '"x":}';
        $result = (new JsonParser())->parse($input, $this->context());
        self::assertSame(ParseOutcome::Invalid, $result->outcome);
        self::assertNull($result->value());
        self::assertSame([ParseCode::UnexpectedBom, ParseCode::DuplicateMember, ParseCode::DuplicateMember,
            ParseCode::InvalidJson, ParseCode::InvalidJson, ParseCode::InvalidJson], array_column($result->diagnostics, 'code'));
        self::assertSame([1,2,3,3,3,4], array_column($result->diagnostics, 'line'));
        foreach ($result->diagnostics as $issue) {
            self::assertSame(Severity::Error, $issue->severity);
            self::assertStringContainsString('RFC 8259', $issue->reference);
            self::assertNotSame('', $issue->message);
        }
        self::assertStringNotContainsString('marker', json_encode($result, \JSON_THROW_ON_ERROR));
    }

    public function testInvalidRepresentationsNeverReturnModels(): void
    {
        foreach (['', ' ', '01', '-01', '+1', '1.', '.3', '1e-', 'NaN', 'True', '[]{}', '[0,]', '{"a":1,}',
            '{a:1}', '{"a" 1}', '[true false]', '"\ud800"', '"\udfff"', '"\x"', '"unfinished', "\"\0\"", "\"\n\"",
            '{"a":0,"a":1}', '{"a":{"a":1,"\u0061":0}}', '[{"𝄞":1,"\ud834\udd1e":2}]', "\xef\xbb\xbf{}"] as $input) {
            $result = (new JsonParser())->parse($input, $this->context());
            self::assertSame(ParseOutcome::Invalid, $result->outcome);
            self::assertNull($result->value());
        }
        $result = (new JsonParser())->parse("[\r\n\"\xff\"]", $this->context());
        self::assertSame(ParseCode::InvalidUtf8, $result->diagnostics[0]->code);
        self::assertSame(2, $result->diagnostics[0]->line);
    }

    public function testExactCeilings(): void
    {
        $parser = new JsonParser();
        $this->parsed($parser, str_repeat('[', 32) . '0' . str_repeat(']', 32));
        $this->parsed($parser, str_pad('{}', 262144));
        $wide = '{"version":1,"label":"fixture","wide":[' . str_repeat('0,', 8188) . '0';
        $this->parsed($parser, $wide . ']}');
        foreach ([
            [str_repeat('[', 33), ParseCode::DepthLimit],
            [str_pad('{}', 262145), ParseCode::InputBytesLimit],
            [$wide . ',1]}', ParseCode::ElementLimit],
        ] as [$input, $code]) {
            $result = $parser->parse($input, $this->context());
            self::assertSame(ParseOutcome::LimitExceeded, $result->outcome);
            self::assertNull($result->value());
            self::assertSame($code, $result->diagnostics[0]->code);
        }
    }

    public function testSmallerLimitsAndFailurePrecedence(): void
    {
        $context = $this->context(null, new ParseLimits(24, 1, 2));
        $parser = new JsonParser();
        self::assertSame(ParseOutcome::Parsed, $parser->parse('[1,2]', $context)->outcome);
        self::assertSame(ParseCode::DepthLimit, $parser->parse('[{}]', $context)->diagnostics[0]->code);
        $result = $parser->parse('{"a":0,"a":1,"a":2}', $context);
        self::assertSame(ParseOutcome::LimitExceeded, $result->outcome);
        self::assertSame([ParseCode::DuplicateMember, ParseCode::ElementLimit], array_column($result->diagnostics, 'code'));
        self::assertSame(ParseCode::InputBytesLimit, $parser->parse(str_repeat("\xff", 25), $context)->diagnostics[0]->code);
        $this->expectException(InvalidArgumentException::class);
        new ParseLimits(maxDepth: 33);
    }

    public function testSensitiveDataNeedsExplicitAccess(): void
    {
        $context = new ParseContext(new DateTimeImmutable('@0'), 'fixture', 1, 'https://example.invalid/?marker', 'Application/JSON', ['x' => 'marker']);
        $result = (new JsonParser())->parse('{"marker":"marker"}', $context);
        self::assertSame('marker', $result->value()?->member('marker')?->scalar());
        self::assertStringNotContainsString('marker', json_encode([$context,$result,$result->value()], \JSON_THROW_ON_ERROR));
        $this->expectException(LogicException::class);
        serialize($result);
    }

    public function testSyntheticProfile(): void
    {
        foreach (['{"version":2,"future":true}', '[]', '{"version":1,"label":2}', '{}'] as $i => $input) {
            $result = $this->fixture($input);
            self::assertSame($i === 0 ? ParseOutcome::Unsupported : ParseOutcome::Invalid, $result->outcome);
            self::assertNull($result->value());
        }
        self::assertSame(ParseOutcome::Parsed, $this->fixture('{"version":1,"label":"fixture"}')->outcome);
        self::assertCount(2, $this->fixture('{}')->diagnostics);
        self::assertSame(ParseOutcome::Unsupported, (new JsonParser())->parse('fixture', $this->context('application/xml'))->outcome);
    }
    private function context(?string $type = 'application/json', ParseLimits $limits = new ParseLimits()): ParseContext
    {
        return new ParseContext(new DateTimeImmutable('2026-12-02T00:00:00Z'), 'fixture-1', 1, mediaType: $type, limits: $limits);
    }

    /** @param WireParser<JsonValue> $parser */
    private function parsed(WireParser $parser, string $input): JsonValue
    {
        $result = $parser->parse($input, $this->context());
        self::assertSame(ParseOutcome::Parsed, $result->outcome);
        self::assertSame([], $result->diagnostics);
        $value = $result->value();
        self::assertNotNull($value);

        return $value;
    }

    /** @return ParseResult<JsonValue|null> */
    private function fixture(string $input): ParseResult
    {
        $root = $this->parsed(new JsonParser(), $input);
        $version = $root->member('version');
        if ($version?->kind === JsonKind::Number && $version->scalar() === '2') {
            return new ParseResult(ParseOutcome::Unsupported, null, [
                new Diagnostic(ParseCode::UnsupportedVersion, 1, 'Unsupported version.', 'Fixture §1'),
            ]);
        }
        $issues = [];
        if ($version?->kind !== JsonKind::Number || $version->scalar() !== '1') {
            $issues[] = new Diagnostic(ParseCode::InvalidField, 1, 'Expected version one.', 'Fixture §1');
        }
        if ($root->member('label')?->kind !== JsonKind::String) {
            $issues[] = new Diagnostic(ParseCode::InvalidField, 1, 'Expected a label.', 'Fixture §2');
        }

        return $issues === [] ? new ParseResult(ParseOutcome::Parsed, $root) : new ParseResult(ParseOutcome::Invalid, null, $issues);
    }
}
