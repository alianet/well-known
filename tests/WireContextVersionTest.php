<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Wire\JsonDocumentParser;
use Alianet\WellKnown\Wire\JsonParser;
use Alianet\WellKnown\Wire\ParseCode;
use Alianet\WellKnown\Wire\ParseContext;
use Alianet\WellKnown\Wire\ParseLimits;
use Alianet\WellKnown\Wire\ParseOutcome;
use Alianet\WellKnown\Wire\TextParser;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class WireContextVersionTest extends TestCase
{
    public function testEveryParserRejectsFutureProfileBeforeReadingBytesOrRepresentation(): void
    {
        $parsers = [new JsonParser()];
        foreach (ValidationProfile::cases() as $profile) {
            foreach (Standard::cases() as $standard) {
                $parsers[] = new JsonDocumentParser($standard, $profile);
                $parsers[] = new TextParser($standard, $profile);
            }
        }
        foreach ($parsers as $parser) {
            foreach (['{}', "\xff", str_repeat('[', 33)] as $bytes) {
                $result = $parser->parse($bytes, new ParseContext(new DateTimeImmutable('@0'), 'fixture', 999, mediaType: 'application/xml'));
                self::assertSame(ParseOutcome::Unsupported, $result->outcome);
                self::assertNull($result->value());
                self::assertSame([ParseCode::UnsupportedVersion], array_column($result->diagnostics, 'code'));
            }
            $result = $parser->parse('12345', new ParseContext(new DateTimeImmutable('@0'), 'fixture', 999, limits: new ParseLimits(maxBytes: 4)));
            self::assertSame(ParseOutcome::LimitExceeded, $result->outcome);
            self::assertNull($result->value());
            self::assertSame([ParseCode::InputBytesLimit], array_column($result->diagnostics, 'code'));
        }
    }

    public function testSupportedVersionIgnoresInformationalMetadata(): void
    {
        foreach ([new ParseContext(new DateTimeImmutable('@0'), 'unverified-revision', 1),
            new ParseContext(new DateTimeImmutable('2999-01-01'), 'another-revision', 1)] as $context) {
            $result = (new JsonParser())->parse('{"version":999}', $context);
            self::assertSame(ParseOutcome::Parsed, $result->outcome);
            self::assertSame('999', $result->value()?->member('version')?->scalar());
        }
        $result = (new JsonParser())->parse('{}', new ParseContext(new DateTimeImmutable('@0'), 'fixture', 999));
        self::assertSame(ParseOutcome::Unsupported, $result->outcome);
        self::assertNull($result->value());
        self::assertSame(ParseCode::UnsupportedVersion, $result->diagnostics[0]->code);
    }

    public function testMinimalContextAndProtocolVersionsRemainSeparate(): void
    {
        $context = new ParseContext();
        self::assertNull($context->evaluatedAt);
        self::assertNull($context->specificationRevision);
        self::assertNull($context->retrievalUri());
        self::assertSame(1, $context->profileVersion);
        self::assertSame(ParseOutcome::Parsed, (new JsonParser())->parse('{"version":999}', $context)->outcome);
        foreach (ValidationProfile::cases() as $profile) {
            self::assertSame(ParseOutcome::Parsed, (new JsonDocumentParser(Standard::Jwks, $profile))->parse('{"keys":[]}', $context)->outcome);
            $parser = new TextParser(Standard::MtaSts, $profile);
            self::assertSame(ParseOutcome::Parsed, $parser->parse("version: STSv1\nmode: none\nmax_age: 0\n", $context)->outcome);
            $result = $parser->parse("version: STSv999\nmode: none\nmax_age: 0\n", $context);
            self::assertSame(ParseOutcome::Unsupported, $result->outcome);
            self::assertNull($result->value());
            self::assertContains(ParseCode::UnsupportedVersion, array_column($result->diagnostics, 'code'));
        }
    }

    public function testExistingPositionalAndNamedArgumentsRetainTheirMeaning(): void
    {
        $now = new DateTimeImmutable('@0');
        $limits = new ParseLimits(maxBytes: 100);
        $positional = new ParseContext($now, 'fixture', 1, 'https://example.org/', 'application/json', ['x' => 'value'], $limits);
        $named = new ParseContext(
            evaluatedAt: $now,
            specificationRevision: 'fixture',
            profileVersion: 1,
            retrievalUri: 'https://example.org/',
            mediaType: 'application/json',
            parameters: ['x' => 'value'],
            limits: $limits
        );
        foreach ([$positional, $named] as $context) {
            self::assertSame($now, $context->evaluatedAt);
            self::assertSame('fixture', $context->specificationRevision);
            self::assertSame(1, $context->profileVersion);
            self::assertSame('https://example.org/', $context->retrievalUri());
            self::assertSame('application/json', $context->mediaType());
            self::assertSame(['x' => 'value'], $context->parameters());
            self::assertSame($limits, $context->limits);
        }
    }

    public function testInvalidContextValuesRemainRejected(): void
    {
        foreach ([static fn(): ParseContext => new ParseContext(profileVersion: 0),
            static fn(): ParseContext => new ParseContext(profileVersion: -1),
            static fn(): ParseContext => new ParseContext(specificationRevision: ''),
            static fn(): ParseContext => new ParseContext(specificationRevision: '  '),
            static fn(): ParseContext => new ParseContext(parameters: ['charset' => 'utf-8'])] as $construct) {
            try {
                $construct();
                self::fail('Expected invalid context rejection.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Invalid parser context.', $exception->getMessage());
            }
        }
    }
}
