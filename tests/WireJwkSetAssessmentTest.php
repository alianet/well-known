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

final class WireJwkSetAssessmentTest extends TestCase
{
    public function testAssessmentRetainsRawNodesAndOrder(): void
    {
        $rsa = ['kty' => 'RSA', 'n' => 'AQID', 'e' => 'AQAB'];
        $skipped = [['kty' => 'future', 'material' => 'marker'], ['kty' => 'OKP', 'crv' => 'future', 'x' => 'AQID'],
            ['kty' => 'RSA', 'n' => 'AQID'], ['n' => 'AQID']];
        foreach (ValidationProfile::cases() as $profile) {
            $parser = new JsonDocumentParser(Standard::Jwks, $profile);
            $keys = [$rsa + ['kid' => 'first'], ...$skipped, $rsa + ['kid' => 'last']];
            $result = $parser->parse(json_encode(['keys' => $keys], \JSON_THROW_ON_ERROR), new ParseContext());
            self::assertSame(ParseOutcome::Parsed, $result->outcome);
            $raw = $result->value();
            self::assertNotNull($raw);
            $view = $result->jwkSet();
            self::assertNotNull($view);
            $rawKeys = $raw->member('keys');
            self::assertNotNull($rawKeys);
            $nodes = $rawKeys->children();
            self::assertCount(6, $nodes);
            self::assertSame([$nodes[0], $nodes[5]], $view->keys());
            self::assertSame('marker', $nodes[1]->member('material')?->scalar());
            self::assertNotEmpty($result->diagnostics);
            self::assertSame([
                'JWK skipped from the assessed view.', 'JWK skipped from the assessed view.',
                'Missing required member: e.', 'Missing required member: kty.',
            ], array_column($result->diagnostics, 'message'));
            foreach ($result->diagnostics as $issue) {
                self::assertSame(Severity::Warning, $issue->severity);
            }
            foreach ([[], $skipped] as $empty) {
                $result = $parser->parse(json_encode(['keys' => $empty], \JSON_THROW_ON_ERROR), new ParseContext());
                self::assertSame(ParseOutcome::Parsed, $result->outcome);
                $emptyView = $result->jwkSet();
                self::assertNotNull($emptyView);
                self::assertSame([], $emptyView->keys());
                self::assertCount(\count($empty), $result->value()?->member('keys')?->children() ?? []);
            }
            foreach (['{}', '{"keys":null}', '{"keys":[1]}'] as $bad) {
                $result = $parser->parse($bad, new ParseContext());
                self::assertSame(ParseOutcome::Invalid, $result->outcome);
                self::assertNull($result->value());
                self::assertNull($result->jwkSet());
            }
        }
    }

    public function testGlobalSecretsOverrideSkippedKeys(): void
    {
        foreach (ValidationProfile::cases() as $profile) {
            foreach ([['kty' => 'future', 'd' => 'marker'], ['kty' => 'oct', 'k' => 'marker'],
                ['nested' => ['kty' => 'RSA', 'd' => 'marker']], ['secretKey' => 'marker'],
                ['extension' => ['-----BEGIN PRIVATE KEY-----' => 'marker']]] as $secret) {
                foreach (['{"keys":[{"kty":"future","extension":%s}]}', '{"keys":[],"extension":%s}'] as $template) {
                    $result = (new JsonDocumentParser(Standard::Jwks, $profile))->parse(
                        \sprintf($template, json_encode($secret, \JSON_THROW_ON_ERROR)),
                        new ParseContext(),
                    );
                    self::assertSame(ParseOutcome::Invalid, $result->outcome);
                    self::assertNull($result->value());
                    self::assertNull($result->jwkSet());
                    foreach ($result->diagnostics as $issue) {
                        self::assertStringNotContainsString('marker', $issue->message);
                    }
                }
            }
        }
    }

    public function testDidDoesNotAcquireSetTolerance(): void
    {
        foreach (ValidationProfile::cases() as $profile) {
            $result = (new JsonDocumentParser(Standard::DidWeb, $profile))->parse(
                '{"id":"did:web:example.com","verificationMethod":[{"id":"did:web:example.com#k","type":"JsonWebKey2020",'
                . '"controller":"did:web:example.com","publicKeyJwk":{"kty":"future"}}]}',
                new ParseContext(),
            );
            self::assertSame(ParseOutcome::Unsupported, $result->outcome);
            self::assertNull($result->value());
            self::assertNull($result->jwkSet());
        }
    }
}
