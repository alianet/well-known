<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\Origin;
use Alianet\WellKnown\Http\PkiProof;
use Alianet\WellKnown\Http\PkiValidation;
use Alianet\WellKnown\Http\PkiValidationHandler;
use Alianet\WellKnown\Http\ServiceResolver;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class PkiValidationTest extends TestCase
{
    private const string BASE = '/.well-known/pki-validation/';

    public function testLookup(): void
    {
        $handler = new class implements PkiValidationHandler {
            public function lookup(Origin $origin, string $filename): ?PkiProof
            {
                return match ($filename) {
                    'unknown' => null,
                    'bad' => new PkiProof($origin, $filename, 'PRIVATE KEY', 'KEY'),
                    'wrong' => new PkiProof(Origin::fromString('https://other.example'), $filename, 'proof123', 'proof123'),
                    'alias' => new PkiProof($origin, 'other', 'proof123', 'proof123'),
                    default => new PkiProof($origin, $filename, "proof123\r\nCA", 'proof123'),
                };
            }
        };
        foreach (ValidationProfile::cases() as $profile) {
            $host = $profile === ValidationProfile::Strict ? 'http://example.org' : 'http://[::1]:8080';
            $resolver = new ServiceResolver([$host => [new PkiValidation($handler)]], $profile);
            $path = self::BASE . str_repeat('a', 252) . '.AZ';
            $request = new EndpointContext($host, 'GET', $path);
            self::assertNull((new ServiceResolver())->resolve($request));
            self::assertNull($resolver->resolve(new EndpointContext('https://example.org', 'GET', $path)));
            $get = $resolver->resolve($request);
            self::assertSame(200, $get?->statusCode);
            self::assertSame("proof123\r\nCA", $get->body);
            self::assertSame(['no-store'], $get->headers['Cache-Control']);
            self::assertSame(['nosniff'], $get->headers['X-Content-Type-Options']);
            self::assertSame(['text/plain'], $get->headers['Content-Type']);
            $head = $resolver->resolve(new EndpointContext($host, 'HEAD', $path));
            self::assertSame($get->headers, $head?->headers);
            self::assertSame('', $head->body);
            $post = $resolver->resolve(new EndpointContext($host, 'POST', $path));
            self::assertSame(405, $post?->statusCode);
            self::assertSame(['GET, HEAD'], $post->headers['Allow']);
            self::assertSame(413, $resolver->resolve(new EndpointContext($host, 'GET', $path, body: 'x'))?->statusCode);
            foreach (['unknown' => 404, 'wrong' => 404, 'alias' => 404, 'proof123.txt' => 404, 'bad' => 500, '%61' => 404] as $id => $status) {
                $result = $resolver->resolve(new EndpointContext($host, 'GET', self::BASE . $id));
                self::assertSame($status, $result?->statusCode);
                self::assertSame('', $result->body);
            }
            self::assertSame(404, $resolver->resolve(new EndpointContext($host, 'GET', $path, 'a=proof%3123'))?->statusCode);
            self::assertSame(404, $resolver->resolve(new EndpointContext($host, 'GET', $path, headers: ['X' => ['proof123']]))?->statusCode);
            foreach (['', '.hidden', '%2ehidden', 'a/b', '%2F', '%00', '..', 'a..b', str_repeat('a', 256)] as $id) {
                self::assertNull($resolver->resolve(new EndpointContext($host, 'GET', self::BASE . $id)));
            }
        }
    }

    public function testResponseLimits(): void
    {
        $max = str_repeat('x', PkiProof::MAX_BYTES);
        $origin = Origin::fromString('http://example.org');
        self::assertSame($max, (new PkiProof($origin, 'a', $max, 'xxx'))->body);
        foreach ([$max . 'x', '', "x\0", "x\xff", "x\r", '-----BEGIN PRIVATE KEY-----x', 'missing'] as $body) {
            try {
                new PkiProof($origin, 'a', $body, 'x');
                self::fail('Unsafe proof accepted.');
            } catch (InvalidArgumentException $error) {
                self::assertSame('Invalid CA proof.', $error->getMessage());
            }
        }
        $provider = new PkiValidation('/proofs');
        $resolver = new ServiceResolver(['https://example.org' => [$provider]]);
        $result = $resolver->resolve(new EndpointContext('https://example.org', 'GET', self::BASE . 'A.txt', 'x=1'));
        self::assertSame(307, $result?->statusCode);
        self::assertSame(['/proofs/A.txt'], $result->headers['Location']);
        foreach (['//evil.example', 'https://ca.example:8443', 'http://example.org', '/.well-known/pki-validation', '/a/../b', "/a\r\n", '/a?x'] as $target) {
            try {
                new PkiValidation($target);
                self::fail('Unsafe redirect accepted.');
            } catch (InvalidArgumentException $error) {
                self::assertStringContainsString('pki-validation', $error->getMessage());
            }
        }
        $this->expectException(InvalidArgumentException::class);
        new ServiceResolver(['https://example.org:8443' => [$provider]]);
    }
}
