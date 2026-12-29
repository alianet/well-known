<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Wire\JsonDocumentParser;
use Alianet\WellKnown\Wire\ParseCode;
use Alianet\WellKnown\Wire\ParseContext;
use Alianet\WellKnown\Wire\ParseOutcome;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class WireDidUniquenessTest extends TestCase
{
    public function testDefinitionsAndReferences(): void
    {
        $id = 'did:example:subject#sensitive-marker';
        $method = ['id' => $id, 'type' => 'ExampleKey', 'controller' => 'did:example:subject',
            'extra' => ['a' => [true, null, 1], 'b' => 'value']];
        $reordered = array_reverse($method, true);
        $reordered['extra'] = array_reverse($method['extra'], true);
        $service = ['id' => 'urn:example:sensitive-marker', 'type' => 'Example', 'serviceEndpoint' => 'https://example.org/a'];
        $cases = [
            [false, ['service' => [$service, $service]]],
            [false, ['service' => [$service, ['serviceEndpoint' => 'https://example.org/b'] + $service]]],
            [false, ['verificationMethod' => [$method, $method]]],
            [false, ['authentication' => [$method, $method]]],
            [false, ['authentication' => [$id, $id]]],
            [false, ['verificationMethod' => [$method], 'authentication' => [['type' => 'OtherKey'] + $method]]],
            [false, ['authentication' => [$method], 'assertionMethod' => [['controller' => 'did:example:other'] + $method]]],
            [false, ['authentication' => [$method], 'keyAgreement' => [['extra' => ['a' => [null, true, 1], 'b' => 'value']] + $method]]],
            [true, ['verificationMethod' => [$method], 'authentication' => [$id], 'assertionMethod' => [$id]]],
            [true, ['authentication' => [$method], 'assertionMethod' => [$reordered]]],
            [true, ['verificationMethod' => [$method], 'authentication' => [$reordered]]],
            [true, ['verificationMethod' => [$method, ['id' => $id . '2'] + $method]]],
            [true, ['service' => [$service, ['id' => 'urn:example:other'] + $service]]],
        ];
        foreach (['did:example:subject#Sensitive-marker', 'did:example:subject#%73ensitive-marker',
            'did:example:subject#%7a', 'did:example:subject#%7A'] as $different) {
            $cases[] = [true, ['verificationMethod' => [$method, ['id' => $different] + $method]]];
        }
        $key = ['kty' => 'OKP', 'crv' => 'Ed25519', 'x' => str_repeat('A', 43)];
        $public = $method + ['publicKeyJwk' => $key];
        foreach (['authentication', 'assertionMethod', 'keyAgreement', 'capabilityInvocation', 'capabilityDelegation'] as $name) {
            $cases[] = [true, ['verificationMethod' => [$public], $name => [$id]]];
            $cases[] = [false, ['verificationMethod' => [$public], $name => [
                ['publicKeyJwk' => ['x' => str_repeat('B', 43)] + $key] + $method,
            ]]];
        }
        // Percent-encoded and case-distinct service IDs are not merged either.
        $cases[] = [true, ['service' => [$service, ['id' => 'urn:example:Sensitive-marker'] + $service,
            ['id' => 'urn:example:%73ensitive-marker'] + $service]]];
        foreach (ValidationProfile::cases() as $profile) {
            $parser = new JsonDocumentParser(Standard::DidWeb, $profile);
            foreach ($cases as [$valid, $fields]) {
                $bytes = json_encode(['id' => 'did:web:example.org'] + $fields, \JSON_THROW_ON_ERROR);
                $result = $parser->parse($bytes, new ParseContext(new DateTimeImmutable('@0'), 'test', 1));
                self::assertSame($valid ? ParseOutcome::Parsed : ParseOutcome::Invalid, $result->outcome);
                if ($valid) {
                    self::assertNotNull($result->value());
                    continue;
                }
                self::assertNull($result->value());
                self::assertContains(ParseCode::DuplicateField, array_column($result->diagnostics, 'code'));
                self::assertStringNotContainsString('sensitive-marker', json_encode($result->diagnostics, \JSON_THROW_ON_ERROR));
            }
        }
    }
}
