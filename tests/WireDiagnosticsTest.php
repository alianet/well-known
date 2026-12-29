<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\Severity;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Wire\JsonDocumentParser;
use Alianet\WellKnown\Wire\JsonParser;
use Alianet\WellKnown\Wire\JsonProfile;
use Alianet\WellKnown\Wire\MissingFieldMessages;
use Alianet\WellKnown\Wire\Model\JsonKind;
use Alianet\WellKnown\Wire\ParseCode;
use Alianet\WellKnown\Wire\ParseContext;
use Alianet\WellKnown\Wire\ParseLimits;
use Alianet\WellKnown\Wire\ParseOutcome;
use Alianet\WellKnown\Wire\TextParser;
use PHPUnit\Framework\TestCase;

final class WireDiagnosticsTest extends TestCase
{
    public function testKnownMissingJsonMembersAndSourceLines(): void
    {
        $fixtures = [
            [Standard::WebAuthn, "\n{\"sensitive-name-778\":\"sensitive-value-779\"}", 'origins', 2],
            [Standard::Jwks, '{}', 'keys', 1],
            [Standard::Jwks, "{\"keys\":[\n{\"kty\":\"RSA\",\"n\":\"AQ\"}]}", 'e', 2],
            [Standard::DidWeb, "{\"id\":\"did:web:example.org\",\"service\":[\n{}]}", 'serviceEndpoint', 2],
            [Standard::OAuthServer, '{}', 'issuer', 1],
            [Standard::OAuthServer, '{"token_endpoint_auth_methods_supported":["private_key_jwt"]}', 'token_endpoint_auth_signing_alg_values_supported', 1],
            [Standard::Terraform, '{"login.v1":{"client":"public-client"}}', 'authz', 1],
            [Standard::MatrixClient, '{}', 'm.homeserver', 1],
        ];
        foreach (ValidationProfile::cases() as $profile) {
            foreach ($fixtures as [$standard, $bytes, $name, $line]) {
                $result = (new JsonDocumentParser($standard, $profile))->parse($bytes, new ParseContext());
                $found = false;
                foreach ($result->diagnostics as $issue) {
                    self::assertStringNotContainsString('sensitive-name-778', $issue->message);
                    self::assertStringNotContainsString('sensitive-value-779', $issue->message);
                    if ($issue->code !== ParseCode::MissingField || $issue->message !== 'Missing required member: ' . $name . '.') {
                        continue;
                    }
                    $found = true;
                    self::assertSame($line, $issue->line);
                    self::assertSame($name === 'e' ? Severity::Warning : Severity::Error, $issue->severity);
                }
                self::assertTrue($found, $standard->value . ': ' . $name);
                if ($name === 'e') {
                    self::assertSame(ParseOutcome::Parsed, $result->outcome);
                    self::assertSame([], $result->jwkSet()?->keys());
                } else {
                    self::assertSame(ParseOutcome::Invalid, $result->outcome);
                    self::assertNull($result->value());
                }
            }
            $linked = (new JsonDocumentParser(Standard::DidWeb, $profile))->parse('{"id":"did:web:example.org"}', new ParseContext(mediaType: 'application/did+ld+json'));
            self::assertContains('Missing required member: @context.', array_column($linked->diagnostics, 'message'));
        }
    }

    public function testKnownTextFieldsAndUnknownNames(): void
    {
        foreach (ValidationProfile::cases() as $profile) {
            foreach ([Standard::Security, Standard::Probing, Standard::MtaSts] as $standard) {
                $input = "Sensitive-name-778: sensitive-value-779\n";
                $result = (new TextParser($standard, $profile))->parse($input, new ParseContext());
                self::assertSame(ParseOutcome::Invalid, $result->outcome);
                self::assertNull($result->value());
                $names = $standard === Standard::MtaSts ? ['version', 'mode', 'max_age'] : ['contact', 'expires'];
                self::assertCount(\count($names), $result->diagnostics);
                foreach ($result->diagnostics as $index => $issue) {
                    self::assertSame(ParseCode::MissingField, $issue->code);
                    self::assertSame(1, $issue->line);
                    self::assertSame('Missing required field: ' . $names[$index] . '.', $issue->message);
                }
            }
            $mx = (new TextParser(Standard::MtaSts, $profile))->parse("version: STSv1\nmode: enforce\nmax_age: 0\n", new ParseContext());
            self::assertSame(['Missing required field: mx.'], array_column($mx->diagnostics, 'message'));
        }
        self::assertSame('Missing required member.', MissingFieldMessages::json('sensitive-name-778'));
        self::assertSame('Missing required field.', MissingFieldMessages::text('sensitive-name-778'));
        $root = (new JsonParser())->parse('{}', new ParseContext())->value();
        self::assertNotNull($root);
        $rules = new JsonProfile('Wire profile v1', ValidationProfile::Strict);
        self::assertNull($rules->field($root, 'sensitive-name-778', JsonKind::String));
        $result = $rules->check(Standard::WebAuthn, $root, '{}', 'application/json');
        self::assertSame(['Missing required member.', 'Missing required member: origins.'], array_column($result->diagnostics, 'message'));
        self::assertSame(ParseOutcome::Invalid, $result->outcome);
        self::assertNull($result->value());
    }

    public function testMissingAlternativesAndEntriesHaveFixedDescriptions(): void
    {
        foreach (ValidationProfile::cases() as $profile) {
            foreach ([
                [Standard::AppleAssociation, '{}', 'Expected one of applinks, webcredentials, appclips, activitycontinuation.'],
                [Standard::ApiCatalog, '{"linkset":[]}', 'Expected at least one link in linkset.'],
                [Standard::NodeInfo, '{"links":[]}', 'Expected a supported schema link in links.'],
            ] as [$standard, $bytes, $message]) {
                $result = (new JsonDocumentParser($standard, $profile))->parse($bytes, new ParseContext());
                self::assertSame(ParseOutcome::Invalid, $result->outcome);
                self::assertNull($result->value());
                self::assertContains($message, array_column($result->diagnostics, 'message'));
                self::assertContains(ParseCode::MissingField, array_column($result->diagnostics, 'code'));
            }
            $empty = (new TextParser(Standard::Funding, $profile))->parse('', new ParseContext());
            self::assertSame(ParseOutcome::Invalid, $empty->outcome);
            self::assertSame(['Expected at least one entry.'], array_column($empty->diagnostics, 'message'));
            self::assertSame([ParseCode::MissingField], array_column($empty->diagnostics, 'code'));
        }
    }

    public function testActiveCodesHaveRealEmissionPaths(): void
    {
        $json = new JsonParser();
        $context = new ParseContext();
        $cases = [
            [ParseCode::InvalidUtf8, $json, "\xff", $context],
            [ParseCode::UnexpectedBom, $json, "\xef\xbb\xbf{}", $context],
            [ParseCode::InvalidJson, $json, '{', $context],
            [ParseCode::DuplicateMember, $json, '{"sensitive-name-778":1,"sensitive-name-778":2}', $context],
            [ParseCode::InvalidText, new TextParser(Standard::Security), "Contact: mailto:a@example.org", $context],
            [ParseCode::InvalidShape, new JsonDocumentParser(Standard::WebAuthn), '[]', $context],
            [ParseCode::MissingField, new JsonDocumentParser(Standard::WebAuthn), '{}', $context],
            [ParseCode::InvalidField, new TextParser(Standard::MtaSts), "sensitive-name-778", $context],
            [ParseCode::DuplicateField, new TextParser(Standard::Security), "Expires: 2030-01-01T00:00:00Z\nExpires: 2030-01-01T00:00:00Z\n", $context],
            [ParseCode::UnsupportedVersion, $json, '{}', new ParseContext(profileVersion: 999)],
            [ParseCode::UnsupportedExtension, new JsonDocumentParser(Standard::AssetLinks), '[{"relation":["test/test"],"target":{"namespace":"future"}}]', $context],
            [ParseCode::UnsupportedRepresentation, $json, '{}', new ParseContext(mediaType: 'text/plain')],
            [ParseCode::UnsupportedKeyType, new JsonDocumentParser(Standard::Jwks), '{"keys":[{"kty":"future"}]}', $context],
            [ParseCode::PrivateKey, new JsonDocumentParser(Standard::Jwks), '{"keys":[],"extension":"PRIVATE KEY-----"}', $context],
            [ParseCode::SymmetricKey, new JsonDocumentParser(Standard::Jwks), '{"keys":[{"kty":"oct"}]}', $context],
            [ParseCode::UnassessedService, new JsonDocumentParser(Standard::Terraform), '{"future.v2":"/api"}', $context],
            [ParseCode::UnassessedGrant, new JsonDocumentParser(Standard::Terraform), '{"login.v1":{"client":"public","grant_types":["future"]}}', $context],
            [ParseCode::SkippedOrigin, new JsonDocumentParser(Standard::WebAuthn), '{"origins":["sensitive-value-779"]}', $context],
            [ParseCode::UnknownGpcDate, new JsonDocumentParser(Standard::Gpc), '{}', $context],
            [ParseCode::UnknownGpcSupport, new JsonDocumentParser(Standard::Gpc), '{}', $context],
        ];
        foreach ($cases as [$code, $parser, $bytes, $context]) {
            $result = $parser->parse($bytes, $context);
            self::assertContains($code, array_column($result->diagnostics, 'code'), $code->value);
            foreach ($result->diagnostics as $issue) {
                self::assertStringNotContainsString('sensitive-name-778', $issue->message);
                self::assertStringNotContainsString('sensitive-value-779', $issue->message);
            }
        }
        $covered = array_column($cases, 0);
        // Boundaries are exercised below and in WireDecoderBudgetTest, including exact ceiling + 1.
        $covered = [...$covered, ParseCode::InputBytesLimit, ParseCode::DepthLimit, ParseCode::ElementLimit,
            ParseCode::LineCountLimit, ParseCode::DecoderWorkLimit, ParseCode::LineBytesLimit];
        self::assertEqualsCanonicalizing(ParseCode::cases(), $covered);
    }

    public function testByteDepthElementAndLineBoundaries(): void
    {
        $json = new JsonParser();
        foreach ([
            [new ParseLimits(maxBytes: 2), '{}', '{} ', ParseCode::InputBytesLimit, 1],
            [new ParseLimits(maxDepth: 1), '[]', "[\n[]]", ParseCode::DepthLimit, 2],
            [new ParseLimits(maxElements: 2), '[0,0]', "[0,0,\n0]", ParseCode::ElementLimit, 2],
        ] as [$limits, $at, $over, $code, $line]) {
            $context = new ParseContext(limits: $limits);
            self::assertSame(ParseOutcome::Parsed, $json->parse($at, $context)->outcome);
            $result = $json->parse($over, $context);
            self::assertSame(ParseOutcome::LimitExceeded, $result->outcome);
            self::assertNull($result->value());
            self::assertSame([$code], array_column($result->diagnostics, 'code'));
            self::assertSame($line, $result->diagnostics[0]->line);
        }
        foreach (ValidationProfile::cases() as $profile) {
            $parser = new TextParser(Standard::Trust, $profile);
            foreach (["\n", "\r", "\r\n"] as $separator) {
                $context = new ParseContext(limits: new ParseLimits(maxElements: 2));
                self::assertSame(ParseOutcome::Parsed, $parser->parse('a=b' . $separator . 'c=d' . $separator, $context)->outcome);
                $result = $parser->parse('a=b' . $separator . 'c=d' . $separator . 'e=f' . $separator, $context);
                self::assertSame(ParseOutcome::LimitExceeded, $result->outcome);
                self::assertNull($result->value());
                self::assertSame([ParseCode::LineCountLimit], array_column($result->diagnostics, 'code'));
                self::assertSame(3, $result->diagnostics[0]->line);
            }
            // A whole representation can be one line; there is no separate line-byte ceiling.
            $at = 'extension=' . str_repeat('a', 262134);
            self::assertSame(262144, \strlen($at));
            self::assertSame(ParseOutcome::Parsed, $parser->parse($at, new ParseContext())->outcome);
            $over = $parser->parse($at . 'a', new ParseContext());
            self::assertSame([ParseCode::InputBytesLimit], array_column($over->diagnostics, 'code'));
            self::assertSame(ParseOutcome::LimitExceeded, $over->outcome);
            self::assertNull($over->value());
        }
        self::assertSame('line_bytes_limit', ParseCode::LineBytesLimit->value);
    }
}
