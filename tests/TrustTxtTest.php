<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\InvalidDocument;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Endpoint;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResolver;
use PHPUnit\Framework\TestCase;

final class TrustTxtTest extends TestCase
{
    public function testExactFileAndOriginIsolation(): void
    {
        $records = [
            'member=https://News.example.org/A%2fb?a=b', 'belongto=http://group.example.org',
            'control=https://example.net', 'controlledby=https://owner.example.org',
            'social=acct:news@example.org', 'vendor=https://vendor.example.org', 'contact=Łódź',
            'customer=https://customer.example.org', 'disclosure=/policy/', 'datatrainingallowed=yes',
            'member=https://News.example.org/A%2fb?a=b', 'contact=editor@example.org',
        ];
        $body = implode("\n", $records) . "\n";
        $path = '/.well-known/trust.txt';
        $document = Standard::Trust->provide(['records' => $records]);
        $empty = new EndpointResolver();
        self::assertNull($empty->resolve(new EndpointContext('https://example.com', 'GET', $path)));
        foreach (ValidationProfile::cases() as $profile) {
            $origin = $profile === ValidationProfile::Strict ? 'https://example.com' : 'http://web:8080';
            $resolver = new EndpointResolver([$origin => [Endpoint::discovery($document, $origin, $profile)]]);
            $get = $resolver->resolve(new EndpointContext($origin, 'GET', $path));
            self::assertSame($body, $get?->body);
            self::assertSame(['text/plain; charset=utf-8'], $get->headers['Content-Type']);
            self::assertSame('', $resolver->resolve(new EndpointContext($origin, 'HEAD', $path))?->body);
            self::assertSame(405, $resolver->resolve(new EndpointContext($origin, 'POST', $path))?->statusCode);
            self::assertNull($resolver->resolve(new EndpointContext('https://other.example.com', 'GET', $path)));
        }
    }

    public function testDisclosureOrigin(): void
    {
        $document = Standard::Trust->provide(['records' => ['disclosure=http://web:8080/ethics/']]);
        self::assertSame('/.well-known/trust.txt', Standard::Trust->publicationPath($document, 'http://web:8080'));
        $this->expectException(InvalidDocument::class);
        Standard::Trust->publicationPath($document, 'http://web:8081');
    }

    public function testSizeIncludesFinalLineFeed(): void
    {
        $line = 'contact=' . str_repeat('a', 262144 - 9);
        $document = Standard::Trust->provide(['records' => [$line]]);
        self::assertSame($line . "\n", Standard::Trust->render($document)->body);
        $tooLarge = Standard::Trust->provide(['records' => [$line . 'x']]);
        self::assertFalse(Standard::Trust->validate($tooLarge)->isValid());
    }

    public function testInvalidRecordsAreRejectedWithoutDisclosure(): void
    {
        foreach ([
            [], [1], ['unknown=secret'], ['contact'], ['contact= '], ["contact=abc\nmember=https://example.com"],
            ["contact=x\r"], ["contact=x\0"], ["contact=\xff"], ["contact=a\u{2028}b"],
            ['member=example.org'], ['vendor=https://bad..example'], ['customer=https://user:pass@example.org'],
            ['social=https:///missing'], ['control=https://example.org/%xx'], ['disclosure=//external.example.org'],
            ['controlledby=https://a.example', 'contact=abc', 'controlledby=https://b.example'],
            ['datatrainingallowed=true'], ['datatrainingallowed=yes', 'datatrainingallowed=no'],
            ['contact=https://user:pass@example.org'], ['social=acct:missing'],
            ['contact=-----BEGIN PRIVATE KEY-----'],
        ] as $records) {
            $document = Standard::Trust->provide(['records' => $records]);
            foreach (ValidationProfile::cases() as $profile) {
                $result = Standard::Trust->validate($document, profile: $profile);
                self::assertFalse($result->isValid());
                self::assertStringNotContainsString('PRIVATE KEY', $result->issues[0]->message);
            }
        }
    }
}
