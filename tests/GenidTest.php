<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\Genid;
use Alianet\WellKnown\Http\GenidDescription;
use Alianet\WellKnown\Http\GenidHandler;
use Alianet\WellKnown\Http\Origin;
use Alianet\WellKnown\Http\ServiceResolver;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class GenidTest extends TestCase
{
    private const string BASE = '/.well-known/genid/';

    public function testLookup(): void
    {
        $handler = new class implements GenidHandler {
            public function lookup(Origin $origin, string $id): GenidDescription|string|null
            {
                return match ($id) {
                    'unknown' => null,
                    'bad' => '//evil.example',
                    'redirect' => '/rdf/item',
                    default => new GenidDescription('# ' . $origin->canonical() . '/' . $id),
                };
            }
        };
        foreach (ValidationProfile::cases() as $profile) {
            $host = $profile === ValidationProfile::Strict ? 'http://example.org' : 'http://[::1]:8080';
            $resolver = new ServiceResolver([$host => [new Genid($handler)]], $profile);
            $path = self::BASE . str_repeat('a', 252) . '.~Z';
            $request = new EndpointContext($host, 'GET', $path);
            self::assertNull((new ServiceResolver())->resolve($request));
            self::assertNull($resolver->resolve(new EndpointContext('https://example.org', 'GET', $path)));
            $get = $resolver->resolve($request);
            self::assertSame(200, $get?->statusCode);
            self::assertSame('# ' . $host . '/' . basename($path), $get->body);
            self::assertSame(['text/turtle'], $get->headers['Content-Type']);
            $head = $resolver->resolve(new EndpointContext($host, 'HEAD', $path));
            self::assertSame($get->headers, $head?->headers);
            self::assertSame('', $head->body);
            $post = $resolver->resolve(new EndpointContext($host, 'POST', $path));
            self::assertSame(405, $post?->statusCode);
            self::assertSame(['GET, HEAD'], $post->headers['Allow']);
            self::assertSame(413, $resolver->resolve(new EndpointContext($host, 'GET', $path, body: 'x'))?->statusCode);
            foreach (['unknown' => 404, 'redirect' => 303, 'bad' => 500, '%61' => 404] as $id => $status) {
                $result = $resolver->resolve(new EndpointContext($host, 'GET', self::BASE . $id));
                self::assertSame($status, $result?->statusCode);
                self::assertSame('', $result->body);
                self::assertSame($status === 303 ? ['/rdf/item'] : null, $result->headers['Location'] ?? null);
            }
            foreach (['', 'a/b', '%2F', '%00', '..', 'a..b', str_repeat('a', 256)] as $id) {
                self::assertNull($resolver->resolve(new EndpointContext($host, 'GET', self::BASE . $id)));
            }
        }
    }

    public function testResponseLimits(): void
    {
        $max = str_repeat('x', GenidDescription::MAX_BYTES);
        self::assertSame($max, (new GenidDescription($max))->body);
        foreach ([$max . 'x', '', "a\0", "\xff", '-----BEGIN PRIVATE KEY-----', '<html>'] as $body) {
            try {
                new GenidDescription($body, $body === '<html>' ? 'text/html' : 'text/turtle');
                self::fail('Unsafe description accepted.');
            } catch (InvalidArgumentException $error) {
                self::assertStringNotContainsString('PRIVATE KEY', $error->getMessage());
            }
        }
        foreach (['//evil.example', 'http://example.org', '/.well-known/genid', '/a/../b', "/a\r\n", '/a?x'] as $target) {
            try {
                new Genid($target);
                self::fail('Unsafe redirect accepted.');
            } catch (InvalidArgumentException $error) {
                self::assertStringContainsString('genid', $error->getMessage());
            }
        }
    }
}
