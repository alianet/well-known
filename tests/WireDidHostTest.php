<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Origin;
use Alianet\WellKnown\Wire\Diagnostic;
use Alianet\WellKnown\Wire\JsonDocumentParser;
use Alianet\WellKnown\Wire\ParseCode;
use Alianet\WellKnown\Wire\ParseContext;
use Alianet\WellKnown\Wire\ParseOutcome;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WireDidHostTest extends TestCase
{
    /** @return iterable<string, array{string, string, ValidationProfile}> */
    public static function identifiers(): iterable
    {
        $cases = [
            'example.org' => 'public', 'ID.example.org' => 'public',
            'example.org%3A443' => 'public', 'example.org%3a8443' => 'public',
            'example.org%3A1' => 'public', 'example.org%3A65535:user:alice' => 'public',
            'example.org:user:alice' => 'public', 'xn--bcher-kva.de' => 'public',
            'localhost' => 'local', 'localhost%3A8085' => 'local',
            'web' => 'local', 'web%3a8080:user' => 'local',
            'id.local' => 'local', 'id.test' => 'local', 'id.internal' => 'local',
            'id.example' => 'local', 'id.invalid' => 'local', 'id.localhost' => 'local',
            'id.alt' => 'local', 'id.arpa' => 'local', 'id.onion' => 'local',
            '127.0.0.1' => 'invalid', '192.0.2.1%3A8443' => 'invalid',
            '127.0.0.1:user' => 'invalid', '%31%32%37.0.0.1' => 'invalid',
            '127%2e0%2e0%2e1' => 'invalid', '127.1' => 'invalid',
            '2130706433' => 'invalid', '0x7f000001%3A443' => 'invalid',
            '[::1]' => 'invalid', '%5B%3A%3A1%5D' => 'invalid',
            '%5b2001%3adb8%3a%3a1%5d%3a443' => 'invalid',
            '%3A%3A1' => 'invalid', '2001%3Adb8%3A%3A1' => 'invalid',
            'example.org%3A0' => 'invalid', 'example.org%3A65536' => 'invalid',
            'example.org%3A080' => 'invalid', 'example.org%3A-1' => 'invalid',
            'example.org%3A' => 'invalid', 'example.org%3Aabc' => 'invalid',
            'example.org%3A443%3A80' => 'invalid', 'example.org%253A443' => 'invalid',
            '%65xample.org' => 'invalid', 'bad..org' => 'invalid',
        ];
        foreach (ValidationProfile::cases() as $profile) {
            foreach ($cases as $identifier => $policy) {
                yield "$profile->value $identifier" => ['did:web:' . $identifier, $policy, $profile];
            }
        }
    }

    #[DataProvider('identifiers')]
    public function testHostPolicy(string $id, string $policy, ValidationProfile $profile): void
    {
        $result = (new JsonDocumentParser(Standard::DidWeb, $profile))->parse(
            json_encode(['id' => $id], \JSON_THROW_ON_ERROR),
            new ParseContext(new DateTimeImmutable('@0'), 'test', 1),
        );
        $accepted = $policy === 'public' || ($policy === 'local' && $profile !== ValidationProfile::Strict);
        self::assertSame($accepted ? ParseOutcome::Parsed : ParseOutcome::Invalid, $result->outcome);
        if (!$accepted) {
            self::assertNull($result->value());
            self::assertContains(ParseCode::InvalidField, array_map(static fn(Diagnostic $issue): ParseCode => $issue->code, $result->diagnostics));
            return;
        }
        self::assertSame($id, $result->value()?->member('id')?->scalar());
    }

    public function testGenericOriginsAndOtherDocumentsKeepLocalSupport(): void
    {
        foreach (['http://127.0.0.1:8080', 'http://[::1]:8080', 'http://web:8080',
            'http://localhost:8085', 'https://192.0.2.1:8443'] as $url) {
            self::assertSame($url, Origin::fromString($url)->canonical());
            foreach (ValidationProfile::cases() as $profile) {
                $result = (new JsonDocumentParser(Standard::HttpOpportunistic, $profile))->parse(
                    json_encode([str_replace('https:', 'http:', $url)], \JSON_THROW_ON_ERROR),
                    new ParseContext(new DateTimeImmutable('@0'), 'test', 1),
                );
                self::assertSame(ParseOutcome::Parsed, $result->outcome);
                self::assertNotNull($result->value());
            }
        }
    }
}
