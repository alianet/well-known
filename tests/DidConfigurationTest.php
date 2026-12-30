<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\InvalidDocument;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Endpoint;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResolver;
use Alianet\WellKnown\Wire\JsonDocumentParser;
use Alianet\WellKnown\Wire\ParseContext;
use Alianet\WellKnown\Wire\ParseOutcome;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class DidConfigurationTest extends TestCase
{
    private const string CONTEXT = 'https://identity.foundation/.well-known/did-configuration/v1';
    private const string DID = 'did:example:alice';
    private const string ORIGIN = 'https://example.com';
    private const array VC = [
        '@context' => ['https://www.w3.org/2018/credentials/v1', self::CONTEXT],
        'type' => ['VerifiableCredential', 'DomainLinkageCredential'],
        'issuer' => self::DID,
        'issuanceDate' => '2025-01-01T00:00:00Z',
        'expirationDate' => '2099-01-01T00:00:00Z',
        'credentialSubject' => ['id' => self::DID, 'origin' => self::ORIGIN],
    ];
    private const array PROOF = [
        'type' => 'Ed25519Signature2020',
        'proofPurpose' => 'assertionMethod',
        'created' => '2025-01-01T00:00:00Z',
        'verificationMethod' => self::DID . '#key',
        'proofValue' => 'zExample',
    ];
    private const array HEADER = ['alg' => 'EdDSA', 'kid' => self::DID . '#key'];
    private const array CLAIMS = ['iss' => self::DID, 'sub' => self::DID, 'vc' => self::VC];

    public function testAdditionalContextsAndTypesSurvivePublication(): void
    {
        $standard = Standard::DidConfiguration;
        $suite = 'https://w3id.org/security/suites/jws-2020/v1';
        foreach ([
            ['@context' => [...self::VC['@context'], $suite]],
            ['type' => ['DomainLinkageCredential', 'ExampleCredential', 'VerifiableCredential']],
            ['@context' => [self::VC['@context'][0], $suite, self::CONTEXT], 'type' => [...self::VC['type'], 'urn:example:type']],
        ] as $extensions) {
            $vc = $extensions + self::VC;
            $token = self::jwt(self::HEADER, ['vc' => $vc] + self::CLAIMS);
            $fields = ['@context' => self::CONTEXT, 'linked_dids' => [$vc + ['proof' => self::PROOF], $token]];
            $document = $standard->provide($fields);
            foreach (ValidationProfile::cases() as $profile) {
                self::assertTrue($standard->validate($document, profile: $profile)->isValid());
                self::assertSame($standard->path(), $standard->publicationPath($document, self::ORIGIN, $profile));
                $body = $standard->render($document, profile: $profile)->body;
                self::assertSame($fields, json_decode($body, true, flags: \JSON_THROW_ON_ERROR));
                $parser = new JsonDocumentParser($standard, $profile);
                self::assertSame(ParseOutcome::Parsed, $parser->parse($body, new ParseContext())->outcome);
            }
        }
    }

    public function testExtensionsCannotReplaceRequiredTerms(): void
    {
        $standard = Standard::DidConfiguration;
        foreach ([
            ['@context' => array_reverse(self::VC['@context'])],
            ['@context' => [self::VC['@context'][0], 'https://example.com/context']],
            ['@context' => [...self::VC['@context'], 'relative']],
            ['@context' => [...self::VC['@context'], self::CONTEXT]],
            ['type' => ['ExampleCredential', 'VerifiableCredential']],
            ['type' => ['DomainLinkageCredential', 'ExampleCredential']],
            ['type' => [...self::VC['type'], "bad\nterm"]],
            ['type' => [...self::VC['type'], ['privateKey' => 'secret']]],
        ] as $invalid) {
            $vc = $invalid + self::VC;
            foreach ([$vc + ['proof' => self::PROOF], self::jwt(self::HEADER, ['vc' => $vc] + self::CLAIMS)] as $entry) {
                $document = $standard->provide(['@context' => self::CONTEXT, 'linked_dids' => [$entry]]);
                self::assertFalse($standard->validate($document)->isValid());
            }
        }
    }

    public function testOrderedCredentialsAndEarliestExpiration(): void
    {
        $standard = Standard::DidConfiguration;
        $token = self::jwt(self::HEADER, ['vc' => ['expirationDate' => '2090-01-01T00:00:00Z'] + self::VC] + self::CLAIMS);
        $fields = ['@context' => self::CONTEXT, 'linked_dids' => [self::VC + ['proof' => self::PROOF], $token]];
        $document = $standard->provide($fields);
        $body = $standard->render($document)->body;
        self::assertSame($fields, json_decode($body, true, flags: \JSON_THROW_ON_ERROR));
        $parser = new JsonDocumentParser($standard);
        self::assertSame(ParseOutcome::Parsed, $parser->parse($body, new ParseContext())->outcome);
        self::assertSame(ParseOutcome::Invalid, $parser->parse(str_replace($token, 'invalid', $body), new ParseContext())->outcome);
        $endpoint = Endpoint::discovery($document, self::ORIGIN, now: new DateTimeImmutable(self::VC['issuanceDate']));
        $resolver = new EndpointResolver([self::ORIGIN => [$endpoint]]);
        $request = new EndpointContext(self::ORIGIN, 'GET', $standard->path());
        self::assertSame($body, $resolver->resolve($request)?->body);
        $expired = $resolver->resolve($request, new DateTimeImmutable('2090-01-01T00:00:00Z'));
        self::assertSame(503, $expired?->statusCode);
        self::assertSame('', $expired->body);
        $this->expectException(InvalidDocument::class);
        $standard->publicationPath($document, 'https://example.com:8443');
    }

    public function testExpiredCredentialKeepsOtherResourcesAvailable(): void
    {
        $standard = Standard::DidConfiguration;
        $expiry = new DateTimeImmutable('2030-01-01T00:00:00Z');
        $expired = ['expirationDate' => '2030-01-01T00:00:00Z'] + self::VC;
        $current = self::VC + ['proof' => self::PROOF];
        $gpc = Standard::Gpc->provide(['gpc' => true, 'lastUpdate' => '2026-12-03']);
        $request = new EndpointContext(self::ORIGIN, 'GET', $standard->path());
        foreach ([$expired + ['proof' => self::PROOF], self::jwt(self::HEADER, ['vc' => $expired] + self::CLAIMS)] as $entry) {
            $document = $standard->provide(['@context' => self::CONTEXT, 'linked_dids' => [$current, $entry]]);
            foreach (ValidationProfile::cases() as $profile) {
                self::assertTrue($standard->validate($document, $expiry->modify('-1 second'), $profile)->isValid());
                self::assertSame('expired', $standard->validate($document, $expiry, $profile)->issues[0]->code);

                // Per-request runtimes rebuild every endpoint after expiry.
                $resolver = new EndpointResolver([self::ORIGIN => [
                    Endpoint::discovery($document, self::ORIGIN, $profile, $expiry),
                    Endpoint::discovery($gpc, self::ORIGIN, $profile, $expiry),
                ]]);
                $result = $resolver->resolve($request, $expiry);
                self::assertSame([503, ''], [$result?->statusCode, $result?->body]);
                $other = new EndpointContext(self::ORIGIN, 'GET', Standard::Gpc->path());
                self::assertSame(200, $resolver->resolve($other, $expiry)?->statusCode);
            }
        }
    }

    public function testExpiryDoesNotHideOtherDefects(): void
    {
        $standard = Standard::DidConfiguration;
        $now = new DateTimeImmutable('2030-01-01T00:00:00Z');
        $valid = self::VC + ['proof' => self::PROOF];
        $expired = ['expirationDate' => '2029-01-01T00:00:00Z'] + $valid;
        $future = ['issuanceDate' => '2031-01-01T00:00:00Z'] + $valid;
        foreach ([
            'invalid_subject' => [$expired, ['issuer' => 'did:example:bob'] + $valid],
            'invalid_validity' => [$future],
            'unknown_field' => [$expired, ['id' => 'forbidden'] + $valid],
        ] as $code => $entries) {
            $document = $standard->provide(['@context' => self::CONTEXT, 'linked_dids' => $entries]);
            self::assertSame($code, $standard->validate($document, $now)->issues[0]->code);
            try {
                Endpoint::discovery($document, self::ORIGIN, now: $now);
                self::fail('Accepted a defective document.');
            } catch (InvalidDocument $error) {
                self::assertSame($code, $error->issue->code);
            }
        }
    }

    public function testReaderIgnoresValidityPeriods(): void
    {
        $valid = self::VC + ['proof' => self::PROOF];
        $past = ['expirationDate' => '2025-06-01T00:00:00Z'] + $valid;
        $future = ['issuanceDate' => '2098-01-01T00:00:00Z'] + $valid;
        $reversed = ['issuanceDate' => '2099-01-01T00:00:00Z'] + $valid;
        $parser = new JsonDocumentParser(Standard::DidConfiguration);
        foreach ([null, new DateTimeImmutable('2025-03-01'), new DateTimeImmutable('2100-01-01')] as $evaluatedAt) {
            $context = new ParseContext($evaluatedAt);
            foreach ([[$past], [$future], [$valid, $past, $future]] as $entries) {
                $bytes = json_encode(['@context' => self::CONTEXT, 'linked_dids' => $entries], \JSON_THROW_ON_ERROR);
                self::assertSame(ParseOutcome::Parsed, $parser->parse($bytes, $context)->outcome);
            }
            foreach ([$reversed, ['proof' => ['privateKeyJwk' => ['d' => 'x']] + self::PROOF] + self::VC] as $entry) {
                $bytes = json_encode(['@context' => self::CONTEXT, 'linked_dids' => [$entry]], \JSON_THROW_ON_ERROR);
                self::assertSame(ParseOutcome::Invalid, $parser->parse($bytes, $context)->outcome);
            }
        }
    }

    public function testLocalOriginsAndInvalidEntries(): void
    {
        $standard = Standard::DidConfiguration;
        $valid = self::VC + ['proof' => self::PROOF];
        $local = $valid;
        $local['credentialSubject']['origin'] = 'http://app:8080';
        $secret = 'PRIVATE-MARKER';
        $invalid = [
            [], [$valid, $local], [self::VC], [['id' => 'forbidden'] + $valid],
            [['issuer' => 'did:example:bob'] + $valid],
            [['expirationDate' => '2026-01-01T00:00:00Z'] + $valid],
            [['issuanceDate' => '2098-01-01T00:00:00Z'] + $valid],
            [['proof' => ['privateKeyJwk' => ['d' => $secret]] + self::PROOF] + self::VC],
            [['proof' => ['proofValue' => "bad\nvalue"] + self::PROOF] + self::VC],
            [self::jwt(['typ' => 'JWT'] + self::HEADER, self::CLAIMS)],
            [self::jwt(['alg' => 'none'] + self::HEADER, self::CLAIMS)],
            [self::jwt(self::HEADER, ['sub' => 'did:example:bob'] + self::CLAIMS)],
            [self::jwt(self::HEADER, ['exp' => 1] + self::CLAIMS)],
            [self::jwt(self::HEADER, ['vc' => $valid] + self::CLAIMS)],
            [self::jwt(self::HEADER, ['vc' => ['privateKey' => $secret] + self::VC] + self::CLAIMS)],
            ['a.b.c'],
        ];
        $now = new DateTimeImmutable('2026-01-01T00:00:00Z');
        foreach (ValidationProfile::cases() as $profile) {
            $document = $standard->provide(['@context' => self::CONTEXT, 'linked_dids' => [$local]]);
            self::assertSame($profile !== ValidationProfile::Strict, $standard->validate($document, $now, $profile)->isValid());
            foreach ($invalid as $entries) {
                $document = $standard->provide(['@context' => self::CONTEXT, 'linked_dids' => $entries]);
                $result = $standard->validate($document, $now, $profile);
                self::assertFalse($result->isValid());
                self::assertStringNotContainsString($secret, json_encode($result, \JSON_THROW_ON_ERROR));
            }
        }
    }

    public function testDetachedProofAndPublicationOrigin(): void
    {
        $standard = Standard::DidConfiguration;
        $proof = self::PROOF;
        unset($proof['proofValue']);
        $proof['type'] = 'Ed25519Signature2018';
        $proof['jws'] = 'eyJhbGciOiJFZERTQSIsImI2NCI6ZmFsc2UsImNyaXQiOlsiYjY0Il19..YWJj';
        $fields = ['@context' => self::CONTEXT, 'linked_dids' => [self::VC + ['proof' => $proof]]];
        $document = $standard->provide($fields);
        self::assertTrue($standard->validate($document)->isValid());
        self::assertSame($standard->path(), $standard->publicationPath($document, 'https://EXAMPLE.com:443'));
        self::assertFalse($standard->validate($standard->provide($fields + ['extra' => true]))->isValid());
        self::assertFalse($standard->validate($standard->provide(['@context' => 'wrong'] + $fields))->isValid());
        $this->expectException(InvalidDocument::class);
        $standard->publicationPath($document, 'https://other.example');
    }

    public function testSizeLimit(): void
    {
        $standard = Standard::DidConfiguration;
        $proof = self::PROOF;
        $fields = ['@context' => self::CONTEXT, 'linked_dids' => [self::VC + ['proof' => $proof]]];
        $size = \strlen($standard->render($standard->provide($fields))->body);
        $fields['linked_dids'][0]['proof']['proofValue'] .= str_repeat('a', 262144 - $size);
        self::assertSame(262144, \strlen($standard->render($standard->provide($fields))->body));
        $fields['linked_dids'][0]['proof']['proofValue'] .= 'a';
        self::assertSame('document_too_large', $standard->validate($standard->provide($fields))->issues[0]->code);
    }

    /**
     * @param array<string, mixed> $header
     * @param array<string, mixed> $claims
     */
    private static function jwt(array $header, array $claims): string
    {
        $encode = static fn(array $data): string => rtrim(strtr(base64_encode(json_encode($data, \JSON_THROW_ON_ERROR)), '+/', '-_'), '=');

        return $encode($header) . '.' . $encode($claims) . '.YWJj';
    }
}
