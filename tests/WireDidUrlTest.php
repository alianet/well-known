<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Wire\JsonDocumentParser;
use Alianet\WellKnown\Wire\ParseContext;
use Alianet\WellKnown\Wire\ParseOutcome;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class WireDidUrlTest extends TestCase
{
    public function testIdentifierRolesInEveryProfile(): void
    {
        $valid = ['did:example:other', 'did:key:z123#Key', 'did:example::a/path/%41?x=/?:@#f/?',
            'did:example:a/?', 'did:example:a%3Ab#key'];
        $invalid = ['https://example.org/key', '#key', '#', '', '/key', '?key', 'key', '//host/key',
            'did:example:a#', 'did:example:a%', 'did:example:a#%GG', 'did:example:a/path%2',
            'did:example:a#two#fragments', 'did:example:a/[x]', 'did:example:a?x=[a]',
            'did:Example:a#key', 'did:example:a:#key', 'did:example:#key', 'did:example:a key',
            "did:example:a\n", 'did:example:a#%00', "did:example:a\tkey", 'did:example:a#white space'];
        foreach (ValidationProfile::cases() as $profile) {
            foreach ([...$valid, ...$invalid] as $id) {
                foreach (['verificationMethod', ...\Alianet\WellKnown\Document\DidWeb::RELATIONSHIPS] as $field) {
                    $method = ['id' => $id, 'type' => 'ExampleKey', 'controller' => 'did:example:owner'];
                    foreach ($field === 'verificationMethod' ? [[$method]] : [[$method], [$id]] as $items) {
                        $data = ['id' => 'did:web:example.org', $field => $items];
                        $result = (new JsonDocumentParser(Standard::DidWeb, $profile))->parse(
                            json_encode($data, \JSON_THROW_ON_ERROR),
                            new ParseContext(new DateTimeImmutable('@0'), 'test', 1),
                        );
                        $accepted = \in_array($id, $valid, true);
                        self::assertSame($accepted ? ParseOutcome::Parsed : ParseOutcome::Invalid, $result->outcome, $id);
                        if (!$accepted) {
                            self::assertNull($result->value());
                            continue;
                        }
                        $item = $result->value()?->member($field)?->children()[0];
                        self::assertSame($id, $item?->member('id')?->scalar() ?? $item?->scalar());
                    }
                }
            }
            foreach (['https://example.org/service', 'urn:example:service', 'did:example:a#service', '#svc', '/svc', 'https://example.org/%GG', 'urn:example:white space'] as $id) {
                $result = (new JsonDocumentParser(Standard::DidWeb, $profile))->parse(
                    json_encode(['id' => 'did:web:example.org', 'service' => [[
                        'id' => $id, 'type' => 'Example', 'serviceEndpoint' => 'https://example.org',
                    ]]], \JSON_THROW_ON_ERROR),
                    new ParseContext(new DateTimeImmutable('@0'), 'test', 1),
                );
                if (\in_array($id, ['#svc', '/svc', 'https://example.org/%GG', 'urn:example:white space'], true)) {
                    self::assertSame(ParseOutcome::Invalid, $result->outcome);
                    self::assertNull($result->value());
                    continue;
                }
                self::assertSame(ParseOutcome::Parsed, $result->outcome);
                self::assertSame($id, $result->value()?->member('service')?->children()[0]->member('id')?->scalar());
            }
        }
    }
}
