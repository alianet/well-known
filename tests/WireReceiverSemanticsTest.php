<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\Severity;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Wire\JsonDocumentParser;
use Alianet\WellKnown\Wire\ParseContext;
use Alianet\WellKnown\Wire\ParseOutcome;
use PHPUnit\Framework\TestCase;

final class WireReceiverSemanticsTest extends TestCase
{
    public function testRelatedOrigins(): void
    {
        foreach (ValidationProfile::cases() as $profile) {
            $parser = new JsonDocumentParser(Standard::WebAuthn, $profile);
            foreach ([['https://example.org', 'not a URL'], ['not a URL'], []] as $origins) {
                $result = $parser->parse(json_encode(['origins' => $origins], \JSON_THROW_ON_ERROR), new ParseContext());
                self::assertSame(ParseOutcome::Parsed, $result->outcome);
                self::assertCount(\count($origins), $result->value()?->member('origins')?->children() ?? []);
                self::assertCount($origins === [] ? 0 : 1, $result->diagnostics);
                foreach ($result->diagnostics as $issue) {
                    self::assertSame(Severity::Warning, $issue->severity);
                    self::assertStringNotContainsString('not a URL', $issue->message);
                }
            }
            foreach (['{}', '{"origins":null}', '{"origins":["https://example.org",1]}'] as $bad) {
                $result = $parser->parse($bad, new ParseContext());
                self::assertSame(ParseOutcome::Invalid, $result->outcome);
                self::assertNull($result->value());
            }
        }
    }

    public function testIndependentGpcUnknowns(): void
    {
        foreach (ValidationProfile::cases() as $profile) {
            $parser = new JsonDocumentParser(Standard::Gpc, $profile);
            foreach (['2000-02-29', '2026-12-31T23:59:59-12:00', '2027-01-01t00:00:00+14:00',
                '2026-01-01T00:00:00.123456789z', '2026-02-29', '1900-02-29', '2026-04-31',
                '2026-01-01T24:00:00Z', '2026-01-01T00:00:00+24:00', null, 1] as $i => $date) {
                foreach ([true, false, 'invalid', null] as $support) {
                    $fields = ['gpc' => $support];
                    if ($date !== null) {
                        $fields['lastUpdate'] = $date;
                    }
                    $result = $parser->parse(json_encode($fields, \JSON_THROW_ON_ERROR), new ParseContext());
                    self::assertSame(ParseOutcome::Parsed, $result->outcome);
                    $assessment = $result->gpc();
                    self::assertNotNull($assessment);
                    self::assertSame(\is_bool($support) ? $support : null, $assessment->support);
                    self::assertSame($i < 4 ? $date : null, $assessment->lastUpdate);
                    self::assertSame($date === 1 ? '1' : $date, $result->value()?->member('lastUpdate')?->scalar());
                    self::assertCount(($i < 4 ? 0 : 1) + (\is_bool($support) ? 0 : 1), $result->diagnostics);
                }
            }
        }
    }
}
