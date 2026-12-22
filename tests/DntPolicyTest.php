<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Endpoint;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResolver;
use PHPUnit\Framework\TestCase;

final class DntPolicyTest extends TestCase
{
    public function testExactFileAndOriginIsolation(): void
    {
        $body = file_get_contents(__DIR__ . '/Fixtures/dnt-policy-1.0.txt');
        self::assertIsString($body);
        $path = '/.well-known/dnt-policy.txt';
        $document = Standard::DntPolicy->provide(['content' => $body]);
        $empty = new EndpointResolver();
        self::assertNull($empty->resolve(new EndpointContext('https://example.com', 'GET', $path)));
        foreach (ValidationProfile::cases() as $profile) {
            $origin = $profile === ValidationProfile::Strict ? 'https://example.com' : 'http://web:8080';
            $resolver = new EndpointResolver([$origin => [Endpoint::discovery($document, $origin, $profile)]]);
            $get = $resolver->resolve(new EndpointContext($origin, 'GET', $path));
            self::assertSame($body, $get?->body);
            self::assertSame(['text/plain'], $get->headers['Content-Type']);
            self::assertSame('', $resolver->resolve(new EndpointContext($origin, 'HEAD', $path))?->body);
            self::assertSame(405, $resolver->resolve(new EndpointContext($origin, 'POST', $path))?->statusCode);
            self::assertNull($resolver->resolve(new EndpointContext('https://other.example.com', 'GET', $path)));
        }
    }

    public function testListedLineEndingAndWhitespaceVariantsRemainDistinct(): void
    {
        $body = file_get_contents(__DIR__ . '/Fixtures/dnt-policy-1.0.txt');
        self::assertIsString($body);
        foreach ([
            str_replace("\n", "\r\n", $body),
            substr($body, 0, -1),
            preg_replace('/ +\n/', "\n", $body),
        ] as $variant) {
            self::assertIsString($variant);
            $document = Standard::DntPolicy->provide(['content' => $variant]);
            self::assertSame($variant, Standard::DntPolicy->render($document)->body);
        }
    }

    public function testAlteredFilesAreRejectedWithoutDisclosure(): void
    {
        $body = file_get_contents(__DIR__ . '/Fixtures/dnt-policy-1.0.txt');
        self::assertIsString($body);
        foreach ([
            '', str_replace('domain', 'tenant', $body), str_replace("\n", "\r", $body), $body . "\n",
            str_replace('Version 1.0', 'Version 9.0', $body), $body . "\0", '-----BEGIN PRIVATE KEY-----',
            str_repeat('a', 65536), str_repeat('a', 65537),
        ] as $invalid) {
            $document = Standard::DntPolicy->provide(['content' => $invalid]);
            foreach (ValidationProfile::cases() as $profile) {
                $result = Standard::DntPolicy->validate($document, profile: $profile);
                self::assertFalse($result->isValid());
                self::assertSame('content', $result->issues[0]->path);
                if ($invalid === '') {
                    continue;
                }
                self::assertStringNotContainsString($invalid, $result->issues[0]->message);
            }
        }
    }
}
