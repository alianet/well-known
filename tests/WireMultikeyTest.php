<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Wire\Base58;
use Alianet\WellKnown\Wire\Base58Budget;
use Alianet\WellKnown\Wire\JsonDocumentParser;
use Alianet\WellKnown\Wire\ParseCode;
use Alianet\WellKnown\Wire\ParseContext;
use Alianet\WellKnown\Wire\ParseOutcome;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class WireMultikeyTest extends TestCase
{
    private const array LENGTHS = [
        0xe7 => 33, 0xea => 48, 0xeb => 96, 0xec => 32, 0xed => 32, 0xee => 144, 0xef => 32,
        0x1200 => 33, 0x1201 => 49, 0x1202 => 67, 0x1203 => 57, 0x1204 => 56, 0x1206 => 33,
        0x120b => 800, 0x120c => 1184, 0x120d => 1568, 0x120e => 1216,
        0x1210 => 1312, 0x1211 => 1952, 0x1212 => 2592, 0x130c => 96, 0x130d => 48,
    ];

    public function testEveryFixedFormatAtItsExactSizeAndAdjacentSizes(): void
    {
        foreach (self::LENGTHS as $codec => $length) {
            foreach ([-1, 0, 1] as $delta) {
                // Synthetic bytes, deliberately no assertion of curve membership or usability.
                $material = "\x02" . str_repeat("\xa5", $length + $delta - 1);
                $raw = self::prefix($codec) . $material;
                $text = self::encode($raw);
                self::assertSame($raw, Base58::decode($text, new Base58Budget()), dechex($codec));
                $this->check($text, $delta === 0 ? ParseOutcome::Parsed : (\strlen($text) > Base58::MAX_TEXT ? ParseOutcome::Unsupported : ParseOutcome::Invalid));
            }
            $this->check(self::encode(self::prefix($codec) . "\x02"), ParseOutcome::Invalid);
            $this->check(self::encode(self::prefix($codec)), ParseOutcome::Invalid);
        }
    }

    public function testPrefixAndAlphabetBoundaries(): void
    {
        foreach (["", "\xed", "\xed\x81\x00", "\xed\x01", "\xff\xff\xff\xff\xff\xff\xff\xff\xff\x01",
            "\x80\x80\x80\x80\x80\x80\x80\x80\x80", "\x80\x00", "\x00\xed\x01"] as $raw) {
            $this->check(self::encode($raw), ParseOutcome::Invalid);
        }
        foreach (["\x01\x02", "\x8f\x24\x02", "\x80\x80\x01\x02", str_repeat("\xff", 8) . "\x7f\x02"] as $raw) {
            $this->check(self::encode($raw), ParseOutcome::Unsupported);
        }
        foreach (['z0', 'zO', 'zI', 'zl', "z2\n", 'z 2'] as $bad) {
            $this->check($bad, ParseOutcome::Invalid);
        }
        $this->check('mAQID', ParseOutcome::Unsupported);
        foreach ([0x1300, 0x1301, 0x130e, 0x130f, 0x1313, 0x131c] as $private) {
            // Prefix only: no private key material in fixtures.
            $this->check(self::encode(self::prefix($private)), ParseOutcome::Invalid, ParseCode::PrivateKey);
        }
        foreach ([0xe7, 0x1200, 0x1201, 0x1202, 0x1206] as $codec) {
            $this->check(self::encode(self::prefix($codec) . "\x04" . str_repeat("\x01", self::LENGTHS[$codec] - 1)), ParseOutcome::Invalid);
        }
    }

    public function testRsaDerStructureAndCanonicalLengths(): void
    {
        foreach (["\x30\x06\x02\x01\x03\x02\x01\x03", "\x30\x07\x02\x02\x00\x80\x02\x01\x03",
            "\x30\x82\x01\x09\x02\x82\x01\x00\x01" . str_repeat("\xff", 255) . "\x02\x03\x01\x00\x01",
            "\x30\x82\x0a\x1c\x02\x82\x0a\x13\x01" . str_repeat("\xff", 2578) . "\x02\x03\x01\x00\x01"] as $der) {
            $this->check(self::encode(self::prefix(0x1205) . $der), ParseOutcome::Parsed);
            $this->check(self::encode(self::prefix(0x1205) . substr($der, 0, -1)), ParseOutcome::Invalid);
            $extra = self::encode(self::prefix(0x1205) . $der . "\x00");
            $this->check($extra, \strlen($extra) > Base58::MAX_TEXT ? ParseOutcome::Unsupported : ParseOutcome::Invalid);
        }
        foreach (["\x30\x80\x02\x01\x03\x02\x01\x03\x00\x00", // indefinite
            "\x30\x81\x06\x02\x01\x03\x02\x01\x03", // nonminimal length
            "\x30\x82\x00\x06\x02\x01\x03\x02\x01\x03", // leading length zero
            "\x30\x06\x02\x01\x80\x02\x01\x03", // negative
            "\x30\x06\x02\x01\x00\x02\x01\x03", // zero
            "\x30\x07\x02\x02\x00\x01\x02\x01\x03", // redundant sign octet
            "\x30\x06\x02\x00\x02\x02\x01\x03", // empty INTEGER
            "\x30\x03\x02\x01\x03", // missing exponent
            "\x30\x09\x02\x01\x03\x02\x01\x03\x02\x01\x03", // extra INTEGER
            "\x30\xff\x01", "\x30\x82\xff\xff", "\x31\x00"] as $der) {
            $this->check(self::encode(self::prefix(0x1205) . $der), ParseOutcome::Invalid);
        }
    }

    public function testTextAndDocumentCeilings(): void
    {
        $largest = self::encode(self::prefix(0x1212) . str_repeat("\xff", 2592));
        self::assertSame(Base58::MAX_TEXT, \strlen($largest));
        self::assertSame(self::prefix(0x1212) . str_repeat("\xff", 2592), Base58::decode($largest, new Base58Budget()));
        $this->check($largest, ParseOutcome::Parsed);
        $this->check($largest . '1', ParseOutcome::Unsupported);
        $this->check('z' . str_repeat('z', Base58::MAX_TEXT - 1), ParseOutcome::Unsupported);
        $context = new ParseContext(new DateTimeImmutable('@0'), 'test', 1);
        $parser = new JsonDocumentParser(Standard::Jwks);
        $json = json_encode(['keys' => [], 'publicKeyMultibase' => $largest, 'padding' => ''], \JSON_THROW_ON_ERROR);
        $json = substr($json, 0, -2) . str_repeat(' ', 262144 - \strlen($json)) . '"}';
        self::assertSame(262144, \strlen($json));
        self::assertSame(ParseOutcome::Parsed, $parser->parse($json, $context)->outcome);
        $over = $parser->parse($json . ' ', $context);
        self::assertSame(ParseOutcome::LimitExceeded, $over->outcome);
        self::assertNull($over->value());
        self::assertSame(ParseCode::InputBytesLimit, $over->diagnostics[0]->code);
        $json = json_encode(['keys' => [], 'extra' => array_fill(0, 2, ['publicKeyMultibase' => $largest]), 'secretKey' => 'marker'], \JSON_THROW_ON_ERROR);
        $over = $parser->parse($json, $context);
        self::assertSame(ParseOutcome::LimitExceeded, $over->outcome);
        self::assertNull($over->value());
        self::assertContains(ParseCode::PrivateKey, array_column($over->diagnostics, 'code'));
        self::assertContains(ParseCode::DecoderWorkLimit, array_column($over->diagnostics, 'code'));
        self::assertSame(ParseOutcome::Parsed, $parser->parse('{"keys":[]}', $context)->outcome);
    }

    public function testDecodePreservesZeroBytesAndAllByteValues(): void
    {
        foreach (["\x00", "\x00\x00\x01", "\x01\x00\x00", "\x00\xff\x00", implode('', array_map(\chr(...), range(0, 255)))] as $raw) {
            self::assertSame($raw, Base58::decode(self::encode($raw), new Base58Budget()));
        }
        self::assertSame("\x61", Base58::decode('z2g', new Base58Budget()));
        self::assertSame("\x62\x62\x62", Base58::decode('za3gV', new Base58Budget()));
    }

    private function check(string $text, ParseOutcome $expected, ?ParseCode $code = null): void
    {
        foreach (ValidationProfile::cases() as $profile) {
            foreach ([Standard::Jwks, Standard::DidWeb] as $standard) {
                $data = $standard === Standard::Jwks ? ['keys' => []] : ['id' => 'did:web:example.org'];
                $data['extension'] = ['publicKeyMultibase' => $text];
                $result = (new JsonDocumentParser($standard, $profile))->parse(
                    json_encode($data, \JSON_THROW_ON_ERROR),
                    new ParseContext(new DateTimeImmutable('@0'), 'test', 1),
                );
                self::assertSame($expected, $result->outcome);
                self::assertSame($expected === ParseOutcome::Parsed, $result->value() !== null);
                if ($code === null) {
                    continue;
                }
                self::assertContains($code, array_column($result->diagnostics, 'code'));
            }
        }
    }

    private static function prefix(int $codec): string
    {
        return \chr(($codec & 127) | 128) . \chr($codec >> 7);
    }

    /** Independent byte-at-a-time encoder; conversion under test uses 13-bit limbs. */
    private static function encode(string $bytes): string
    {
        $alphabet = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';
        $digits = [];
        foreach (str_split($bytes) as $byte) {
            $carry = \ord($byte);
            foreach ($digits as &$digit) {
                $carry += $digit * 256;
                $digit = $carry % 58;
                $carry = intdiv($carry, 58);
            }
            unset($digit);
            while ($carry > 0) {
                $digits[] = $carry % 58;
                $carry = intdiv($carry, 58);
            }
        }

        return 'z' . str_repeat('1', strspn($bytes, "\x00")) . implode('', array_map(static fn(int $d): string => $alphabet[$d], array_reverse($digits)));
    }
}
