<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Wire\Model\TextDocument;
use Alianet\WellKnown\Wire\Model\TextKind;
use Alianet\WellKnown\Wire\OpaqueFile;
use Alianet\WellKnown\Wire\ParseCode;
use Alianet\WellKnown\Wire\ParseContext;
use Alianet\WellKnown\Wire\ParseLimits;
use Alianet\WellKnown\Wire\ParseOutcome;
use Alianet\WellKnown\Wire\TextParser;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class WireTextTest extends TestCase
{
    private const string EXPIRY = "Expires: 2001-02-03T00:00:00.123456789Z\n";

    public function testPublisherRoundTrips(): void
    {
        $now = new DateTimeImmutable('@0');
        $context = new ParseContext($now, 'v1', 1, mediaType: 'Text/Plain', parameters: ['charset' => 'UTF-8']);
        foreach (ValidationProfile::cases() as $profile) {
            $strict = $profile === ValidationProfile::Strict;
            $origin = $strict ? 'https://example.org' : 'http://web:8080';
            $base = ['contact' => ['tel:+123', 'mailto:a@example.com'], 'expires' => '2030-01-01T00:00:00Z'];
            foreach ([
                [Standard::Security, $base + ['canonical' => [$origin . Standard::Security->path()], 'preferred_languages' => ['en', 'pl']]],
                [Standard::Probing, $base + ['canonical' => [$origin . Standard::Probing->path()], 'description' => 'Measurement']],
                [Standard::MtaSts, ['max_age' => 31557600, 'policy_mode' => 'enforce', 'mx' => ['*.example.org', 'mail.example.com']]],
                [Standard::Trust, ['records' => ['social=acct:a@example.org', 'contact=Example', 'disclosure=/policy']]],
                [Standard::Csvm, ['templates' => ['{+url}.json', 'csv-metadata.json']]],
                [Standard::ReputeTemplate, ['templates' => ['https://{service}/{application}/{subject}', 'http://{service}/{application}/{subject}']]],
                [Standard::IcDomains, ['domains' => ['Example.com']]],
                [Standard::Atproto, ['did' => $strict ? 'did:web:example.com' : 'did:web:localhost%3A8000']],
                [Standard::Funding, ['urls' => ['https://example.org/funding.json']]],
                [Standard::TorRelayRsa, ['fingerprints' => [str_repeat('a', 40)]]],
                [Standard::TorRelayEd25519, ['publicKeys' => [str_repeat('A', 43)]]],
            ] as [$standard, $fields]) {
                $body = $standard->render($standard->provide($fields), $now, $profile)->body;
                $result = (new TextParser($standard, $profile))->parse($body, $context);
                self::assertSame([], $result->diagnostics, $standard->value);
                self::assertSame($body, $result->value()?->bytes());
            }
        }
    }

    public function testOpaqueRetentionNeverInterpretsBytes(): void
    {
        foreach ([Standard::DntPolicy, Standard::AppleMerchant, Standard::AppleMerchantTxt] as $standard) {
            $content = $standard === Standard::DntPolicy ? file_get_contents(__DIR__ . '/Fixtures/dnt-policy-1.0.txt') : "aAbb00\r\n";
            $body = $standard->render($standard->provide(['content' => $content]))->body;
            self::assertSame($body, OpaqueFile::retain($body)?->bytes());
            self::assertSame(ParseOutcome::Unsupported, (new TextParser($standard))->parse($body, self::context())->outcome);
        }
        $bytes = "marker\xff\0\r";
        $file = OpaqueFile::retain($bytes);
        self::assertSame($bytes, $file?->bytes());
        self::assertStringNotContainsString('marker', json_encode($file, \JSON_THROW_ON_ERROR));
        self::assertNull(OpaqueFile::retain($bytes, new ParseLimits(maxBytes: 2)));
    }

    public function testSignedDisclosureWithExtensions(): void
    {
        $bytes = "-----BEGIN PGP SIGNED MESSAGE-----\nHash: SHA256\n\n# note\n"
            . "cOnTacT: xmpp:a@example.org\r\nContact: mailto:b@example.org?subject=Report\n"
            . "Encryption: openpgp4fpr:" . str_repeat('F', 40) . "\n" . self::EXPIRY
            . "Preferred-Languages: zh-Hant-TW, en-US\n- -Extra: marker:1\n- -Extra: marker:2\n"
            . "-----BEGIN PGP SIGNATURE-----\nComment: fixture\n\nYWJj\n=AAAA\n-----END PGP SIGNATURE-----\n";
        $doc = self::parsed(Standard::Security, $bytes);
        self::assertTrue($doc->hasOpenPgpEnvelope);
        self::assertSame(['xmpp:a@example.org', 'mailto:b@example.org?subject=Report'], $doc->values('contact'));
        self::assertSame(TextKind::Comment, $doc->entries()[0]->kind);
        self::assertSame(4, $doc->entries()[0]->line);
        self::assertSame('-Extra', $doc->entries()[6]->name());
        self::assertSame(TextKind::Extension, $doc->entries()[6]->kind);
        self::assertSame('marker:2', $doc->entries()[7]->value());
        self::assertStringNotContainsString('marker', json_encode([$doc, $doc->entries()], \JSON_THROW_ON_ERROR));
        foreach ([$bytes . "Contact: tel:+111\n", str_replace("YWJj\n", '', $bytes), substr($bytes, 0, -10)] as $bad) {
            self::invalid(Standard::Security, $bad);
        }
    }

    public function testFieldRulesAndDiagnostics(): void
    {
        $base = "Contact: sip:help@example.org\n" . self::EXPIRY;
        $doc = self::parsed(Standard::Probing, $base . "Description: one\nDescription: two\nX: v\n");
        self::assertSame(['one', 'two'], $doc->values('Description'));
        self::assertFalse($doc->hasOpenPgpEnvelope);
        $bad = $base . "EXPIRES: marker\nContact: http://example.org\nmarker\n";
        $result = (new TextParser(Standard::Security))->parse($bad, self::context());
        self::assertSame([3, 3, 4, 5], array_column($result->diagnostics, 'line'));
        self::assertSame(ParseCode::DuplicateField, $result->diagnostics[0]->code);
        self::assertStringNotContainsString('marker', json_encode($result->diagnostics, \JSON_THROW_ON_ERROR));
        foreach (['', self::EXPIRY, substr($base, 0, -1), str_replace('02-03', '02-30', $base),
            $base . "Preferred-Languages: en\npreferred-languages: pl\n", $base . "Contact: invalid\n",
            $base . "#\0\n", "\xef\xbb\xbf" . $base, $base . "#\xff\n", $base . "Policy: https://\n"] as $bad) {
            self::invalid(Standard::Security, $bad);
        }
    }

    public function testContactSyntaxDoesNotAuthorizeActiveLinks(): void
    {
        foreach (ValidationProfile::cases() as $profile) {
            foreach (['javascript:alert(1)', 'https://user:pass@example.org/contact', 'xmpp:help@example.org'] as $contact) {
                $bytes = 'Contact: ' . $contact . "\n" . self::EXPIRY;
                $result = (new TextParser(Standard::Security, $profile))->parse($bytes, new ParseContext());
                self::assertSame(ParseOutcome::Parsed, $result->outcome);
                $document = $result->value();
                self::assertNotNull($document);
                self::assertSame([$contact], $document->values('Contact'));
                self::assertSame($bytes, $document->bytes());
            }
        }
    }

    public function testLanguageTags(): void
    {
        $base = self::EXPIRY . "Contact: mailto:a@example.org\nPreferred-Languages: ";
        foreach ([Standard::Security, Standard::Probing] as $standard) {
            self::parsed($standard, $base . "zh-Hant-TW, i-klingon, x-a, en-a-bc-x-a, de-CH-1901\n");
            foreach (['en-a', 'en-x', 'i-unknown', 'en-a-bc-A-de', 'de-1901-1901', 'pl--PL', 'en, x'] as $bad) {
                self::invalid($standard, $base . $bad . "\n");
            }
        }
    }

    public function testPolicyUsesFirstSingletonAndEveryMx(): void
    {
        $policy = "version:STSv1\nmode:\ttesting \nmode: none\nmx:a.example.org\r\nmx:*.example.com\nX_a: ż\nmax_age:00001";
        $doc = self::parsed(Standard::MtaSts, $policy);
        self::assertSame(['testing'], $doc->values('mode'));
        self::assertSame(TextKind::IgnoredDuplicate, $doc->entries()[2]->kind);
        self::assertSame(TextKind::Extension, $doc->entries()[5]->kind);
        self::assertSame(['a.example.org', '*.example.com'], $doc->values('mx'));
        self::assertSame(['00001'], $doc->values('max_age'));
        $base = "version: STSv1\nmode:none\nmax_age:0";
        self::parsed(Standard::MtaSts, $base);
        foreach (['enforce', 'NONE'] as $mode) {
            self::invalid(Standard::MtaSts, str_replace('none', $mode, $base));
        }
        foreach (["\nmx:a..b", "\n\n", "\n#bad", "\n_x: y", '1234567899'] as $suffix) {
            self::invalid(Standard::MtaSts, $base . $suffix);
        }
        self::assertSame(ParseOutcome::Unsupported, (new TextParser(Standard::MtaSts))->parse("version:STSv2\n", self::context())->outcome);
    }

    public function testTrustAndLists(): void
    {
        $trust = self::parsed(Standard::Trust, "  # comment\rcontact=a=b\r\ncontact=c\nnew=x\nnew=y");
        self::assertSame(['a=b', 'c'], $trust->values('contact'));
        self::assertSame(TextKind::Extension, $trust->entries()[3]->kind);
        self::invalid(Standard::Trust, "datatrainingallowed=yes\ndatatrainingallowed=no");
        self::invalid(Standard::Trust, 'bad name=value');
        self::parsed(Standard::Csvm, "{url}\r\n{url}\n");
        self::parsed(Standard::IcDomains, "Example.org\r\nexample.org");
        self::parsed(Standard::Funding, "https://example.org/a\r\nhttps://example.org/a");
        self::parsed(Standard::ReputeTemplate, "https://{service}/{application}/{subject}{?future}\r\n");
        self::parsed(Standard::Atproto, " \r\ndid:web:example.org\t\n");
        foreach ([[Standard::TorRelayRsa, str_repeat('a', 40)], [Standard::TorRelayEd25519, str_repeat('A', 43)]] as [$standard, $id]) {
            self::parsed($standard, "# relay\r\n" . $id);
            self::invalid($standard, $id . "\n" . strtoupper($id));
            self::invalid($standard, $id . '=');
        }
        foreach ([
            [Standard::Atproto, "did:web:example.org\ndid:web:example.org"],
            [Standard::Atproto, 'did:web:localhost'],
            [Standard::Csvm, '{url:0}'],
            [Standard::IcDomains, 'https://example.org'],
            [Standard::ReputeTemplate, "https://{service}\nhttps://{service}"],
            [Standard::Funding, 'not a URL'],
        ] as [$standard, $bytes]) {
            self::invalid($standard, $bytes);
        }
    }

    public function testLimitsAndRepresentations(): void
    {
        $parser = new TextParser(Standard::Csvm);
        $context = new ParseContext(new DateTimeImmutable('@0'), 'v1', 1, limits: new ParseLimits(maxBytes: 4, maxElements: 2));
        self::assertSame(ParseOutcome::Parsed, $parser->parse("a\nb\n", $context)->outcome);
        foreach (["\n\n\n" => ParseCode::LineCountLimit, 'abcde' => ParseCode::InputBytesLimit] as $bytes => $code) {
            $result = $parser->parse($bytes, $context);
            self::assertSame(ParseOutcome::LimitExceeded, $result->outcome);
            self::assertSame($code, $result->diagnostics[0]->code);
        }
        $json = new ParseContext(new DateTimeImmutable('@0'), 'v1', 1, mediaType: 'application/json');
        self::assertSame(ParseOutcome::Unsupported, $parser->parse('a', $json)->outcome);
        self::assertSame(ParseOutcome::Parsed, (new TextParser(Standard::Atproto))->parse('did:web:example.com', $json)->outcome);
    }

    public function testPublisherCanExceedConsumerBudget(): void
    {
        $rsa = Standard::TorRelayRsa;
        $ids = array_map(static fn(int $i): string => \sprintf('%040X', $i), range(1, 6400));
        $body = $rsa->render($rsa->provide(['fingerprints' => $ids]))->body;
        self::assertSame(262400, \strlen($body));
        $result = (new TextParser($rsa))->parse($body, self::context());
        self::assertSame(ParseOutcome::LimitExceeded, $result->outcome);
        self::assertNull($result->value());
    }

    private static function context(): ParseContext
    {
        return new ParseContext(new DateTimeImmutable('@0'), 'v1', 1);
    }

    private static function parsed(Standard $standard, string $bytes): TextDocument
    {
        $result = (new TextParser($standard))->parse($bytes, self::context());
        self::assertSame(ParseOutcome::Parsed, $result->outcome, $standard->value);
        $doc = $result->value();
        self::assertNotNull($doc);
        self::assertSame($bytes, $doc->bytes());

        return $doc;
    }

    private static function invalid(Standard $standard, string $bytes): void
    {
        $result = (new TextParser($standard))->parse($bytes, self::context());
        self::assertSame(ParseOutcome::Invalid, $result->outcome, $standard->value);
        self::assertNull($result->value());
    }
}
