<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Wire\JsonDocumentParser;
use Alianet\WellKnown\Wire\ParseContext;
use Alianet\WellKnown\Wire\ParseOutcome;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WireDidPathTest extends TestCase
{
    /** @return iterable<string, array{string, bool, ValidationProfile}> */
    public static function paths(): iterable
    {
        $valid = ['', ':user:alice', '%3A8443:user:alice', '%3a8443:user:alice',
            ':a.b:...:a_b-c', ':%61lice:%7Euser', ':%C3%A9', ':a%3Ab', ':a%20b'];
        $invalid = [':.', ':..', ':%2e', ':%2e%2e', ':.%2E', ':%2E.', ':%2E%2e',
            ':a:%2f:b', ':a%2Fb', ':%5c', ':%5C', ':a\\b', ':a/b', ':', '::a', ':a::b', ':a:',
            ':%', ':%2', ':%GG', ':%252e%252e', ':%252F', ':%255c', ':%25252f',
            ':%25', ':%2561', ':%00', ':%0a', ':%7F', ':%3f', ':%23', ':a~b'];
        foreach (ValidationProfile::cases() as $profile) {
            foreach ([true => $valid, false => $invalid] as $accepted => $paths) {
                foreach ($paths as $path) {
                    yield "$profile->value $path" => ['did:web:example.org' . $path, (bool) $accepted, $profile];
                }
            }
        }
    }

    #[DataProvider('paths')]
    public function testPathStructure(string $id, bool $accepted, ValidationProfile $profile): void
    {
        $result = (new JsonDocumentParser(Standard::DidWeb, $profile))->parse(
            json_encode(['id' => $id], \JSON_THROW_ON_ERROR),
            new ParseContext(new DateTimeImmutable('@0'), 'test', 1),
        );
        self::assertSame($accepted ? ParseOutcome::Parsed : ParseOutcome::Invalid, $result->outcome);
        if (!$accepted) {
            self::assertNull($result->value());
            return;
        }
        self::assertSame($id, $result->value()?->member('id')?->scalar());
    }
}
