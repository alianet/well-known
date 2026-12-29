<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Wire\Base58Budget;
use Alianet\WellKnown\Wire\JsonDocumentParser;
use Alianet\WellKnown\Wire\ParseCode;
use Alianet\WellKnown\Wire\ParseContext;
use Alianet\WellKnown\Wire\ParseOutcome;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class WireDecoderBudgetTest extends TestCase
{
    public function testExactBudgetAndOneBeyond(): void
    {
        $budget = new Base58Budget();
        self::assertTrue($budget->spend(Base58Budget::CEILING - 1));
        self::assertTrue($budget->spend(1));
        self::assertFalse($budget->exceeded());
        self::assertFalse($budget->spend(1));
        self::assertTrue($budget->exceeded());
        self::assertFalse($budget->spend(1));
        self::assertTrue((new Base58Budget())->spend(1));
    }

    public function testParseAtExactWorkCeilingAndOneBeyond(): void
    {
        // A 3543-digit maximum costs 946080; zero digits cost one each.
        $values = [['publicKeyMultibase' => 'z' . str_repeat('z', 3543)]];
        $values = array_merge($values, array_fill(0, 15, ['publicKeyMultibase' => 'z' . str_repeat('1', 3543)]));
        $values[] = ['publicKeyMultibase' => 'z' . str_repeat('1', 775)];
        $parser = new JsonDocumentParser(Standard::Jwks);
        $context = new ParseContext(new DateTimeImmutable(), 'test', 1);
        $at = $parser->parse(json_encode(['keys' => [], 'extensions' => $values], \JSON_THROW_ON_ERROR), $context);
        self::assertSame(ParseOutcome::Invalid, $at->outcome);
        self::assertNotContains(ParseCode::DecoderWorkLimit, array_column($at->diagnostics, 'code'));
        self::assertNull($at->value());
        $values[] = ['publicKeyMultibase' => 'z1'];
        $over = $parser->parse(json_encode(['keys' => [], 'extensions' => $values], \JSON_THROW_ON_ERROR), $context);
        self::assertSame(ParseOutcome::LimitExceeded, $over->outcome);
        self::assertContains(ParseCode::DecoderWorkLimit, array_column($over->diagnostics, 'code'));
        self::assertNull($over->value());
    }

    public function testSharedBudgetSecretsAndReset(): void
    {
        $context = new ParseContext(new DateTimeImmutable(), 'test', 1);
        foreach (ValidationProfile::cases() as $profile) {
            foreach ([Standard::OpenId, Standard::OAuthServer, Standard::OAuthResource, Standard::Jwks, Standard::DidWeb] as $standard) {
                $parser = new JsonDocumentParser($standard, $profile);
                foreach ([[13, 1023], [2500, 70]] as [$count, $length]) {
                    $extensions = array_fill(0, $count, ['publicKeyMultibase' => 'z' . str_repeat('z', $length)]);
                    foreach ([true, false] as $secretFirst) {
                        $secret = ['secret' => 'private key-----'];
                        $data = ['keys' => [], 'extensions' => $extensions];
                        $bytes = json_encode($secretFirst ? $secret + $data : $data + $secret, \JSON_THROW_ON_ERROR);
                        self::assertLessThanOrEqual(262144, \strlen($bytes));
                        $result = $parser->parse($bytes, $context);
                        self::assertSame(ParseOutcome::LimitExceeded, $result->outcome);
                        self::assertNull($result->value());
                        $codes = array_column($result->diagnostics, 'code');
                        self::assertContains(ParseCode::PrivateKey, $codes);
                        self::assertContains(ParseCode::DecoderWorkLimit, $codes);
                    }
                }
                $result = $parser->parse('{"keys":[],"extension":{"publicKeyMultibase":"z0"}}', $context);
                self::assertSame(ParseOutcome::Invalid, $result->outcome);
                self::assertNull($result->value());
                self::assertNotContains(ParseCode::DecoderWorkLimit, array_column($result->diagnostics, 'code'));
            }
        }
    }

    public function testOneLongValueAndPublicPrefix(): void
    {
        $parser = new JsonDocumentParser(Standard::Jwks);
        $context = new ParseContext(new DateTimeImmutable(), 'test', 1);
        $long = json_encode(['keys' => [], 'publicKeyMultibase' => 'z' . str_repeat('z', 1023)], \JSON_THROW_ON_ERROR);
        self::assertSame(ParseOutcome::Unsupported, $parser->parse($long, $context)->outcome);
        $public = '{"keys":[],"publicKeyMultibase":"z6MkeTG3bFFSLYVU7VqhgZxqr6YzpaGrQtFMh1uvqGy1vDnP"}';
        self::assertSame(ParseOutcome::Parsed, $parser->parse($public, $context)->outcome);
    }
}
