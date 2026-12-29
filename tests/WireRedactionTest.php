<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\Severity;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Wire\Diagnostic;
use Alianet\WellKnown\Wire\GpcAssessment;
use Alianet\WellKnown\Wire\JsonParser;
use Alianet\WellKnown\Wire\JsonReader;
use Alianet\WellKnown\Wire\JwkSetAssessment;
use Alianet\WellKnown\Wire\Model\JsonKind;
use Alianet\WellKnown\Wire\Model\JsonValue;
use Alianet\WellKnown\Wire\Model\TextDocument;
use Alianet\WellKnown\Wire\Model\TextEntry;
use Alianet\WellKnown\Wire\Model\TextKind;
use Alianet\WellKnown\Wire\OpaqueFile;
use Alianet\WellKnown\Wire\ParseCode;
use Alianet\WellKnown\Wire\ParseContext;
use Alianet\WellKnown\Wire\ParseLimits;
use Alianet\WellKnown\Wire\ParseOutcome;
use Alianet\WellKnown\Wire\ParseResult;
use Alianet\WellKnown\Wire\TextReader;
use LogicException;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class WireRedactionTest extends TestCase
{
    private const MARKER = 'SYNTHETIC_N7_SECRET';

    public function testEverySensitiveClassHidesStateAndRejectsSerialization(): void
    {
        $node = new JsonValue(JsonKind::String, 1, 0, self::MARKER, self::MARKER);
        $entry = new TextEntry(1, TextKind::Extension, self::MARKER, self::MARKER);
        foreach (ValidationProfile::cases() as $profile) {
            $reader = new TextReader(Standard::Security, $profile, 'RFC 9116');
            $reader->read(self::MARKER . ': ' . self::MARKER . "\n", new ParseLimits());
            $context = new ParseContext(retrievalUri: 'https://example.test/' . self::MARKER);
            $result = (new JsonParser())->parse('{"' . self::MARKER . '":"' . self::MARKER . '"}', $context);
            $objects = [$context, $result, $node, $entry,
                new TextDocument(Standard::Security, self::MARKER, [$entry], false),
                new JsonReader(self::MARKER, new ParseLimits()), $reader,
                new JwkSetAssessment([$node]), new GpcAssessment(true, self::MARKER),
                OpaqueFile::retain(self::MARKER)];
            foreach ($objects as $object) {
                self::assertNotNull($object);
                self::assertStringNotContainsString(self::MARKER, json_encode($object->__debugInfo(), \JSON_THROW_ON_ERROR));
                try {
                    serialize($object);
                    self::fail('Serialization must be rejected.');
                } catch (LogicException $exception) {
                    self::assertSame('Sensitive wire data cannot be serialized.', $exception->getMessage());
                }
            }
            self::assertSame(['outcome' => 'parsed', 'diagnostics' => []], $result->safeDiagnostics());
        }
        self::assertStringContainsString(self::MARKER, var_export($node, true));
        self::assertSame(self::MARKER, (new ReflectionProperty($node, 'name'))->getValue($node));
        self::assertSame(self::MARKER, $node->scalar());
    }

    public function testSafeViewDoesNotTrustCallerSuppliedMessages(): void
    {
        $result = new ParseResult(ParseOutcome::Invalid, null, [
            new Diagnostic(ParseCode::InvalidJson, 2, self::MARKER, self::MARKER),
        ]);
        self::assertSame(['outcome' => 'invalid', 'diagnostics' => [[
            'code' => 'invalid_json', 'line' => 2, 'severity' => Severity::Error->value,
            'message' => 'invalid json.',
        ]]], $result->safeDiagnostics());
        self::assertSame($result->safeDiagnostics(), $result->__debugInfo());
        self::assertStringNotContainsString(self::MARKER, json_encode($result->__debugInfo(), \JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString(self::MARKER, json_encode($result->safeDiagnostics(), \JSON_THROW_ON_ERROR));
        foreach (['{"' . self::MARKER . '":}', '{"' . self::MARKER . '":1,"' . self::MARKER . '":2}'] as $input) {
            $parsed = (new JsonParser())->parse($input, new ParseContext());
            self::assertSame(ParseOutcome::Invalid, $parsed->outcome);
            self::assertNull($parsed->value());
            self::assertNotEmpty($parsed->safeDiagnostics()['diagnostics']);
            self::assertStringNotContainsString(self::MARKER, json_encode($parsed->__debugInfo(), \JSON_THROW_ON_ERROR));
        }
    }
}
