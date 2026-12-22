<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResult;
use Alianet\WellKnown\Http\PathParameter;
use Alianet\WellKnown\Http\ServiceDefinition;
use Alianet\WellKnown\Http\ServicePath;
use Alianet\WellKnown\Http\ServiceProvider;
use Alianet\WellKnown\Http\ServiceResolver;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ServiceResolverTest extends TestCase
{
    private const string PATH = '/.well-known/est/test/';
    private const string HOST = 'https://example.com';

    public function testDispatchAndIsolation(): void
    {
        $path = self::PATH . '%61';
        $request = new EndpointContext(self::HOST, 'GET', $path);
        self::assertNull((new ServiceResolver())->resolve($request));
        $resolver = new ServiceResolver([self::HOST => [$this->provider()]]);
        self::assertSame('a', $resolver->resolve($request)?->body);
        self::assertSame('', $resolver->resolve(new EndpointContext(self::HOST, 'HEAD', $path))?->body);
        $post = new EndpointContext(self::HOST, 'POST', $path, headers: ['x-test' => ['b']], body: "\0\xff");
        self::assertSame(201, $resolver->resolve($post)?->statusCode);
        self::assertSame("ab\0\xff", $resolver->resolve($post)->body);
        self::assertSame(413, $resolver->resolve(new EndpointContext(self::HOST, 'POST', $path, body: '123'))?->statusCode);
        self::assertSame(405, $resolver->resolve(new EndpointContext(self::HOST, 'PUT', $path))?->statusCode);
        foreach (['https://other.example', 'https://example.com:8443', 'http://example.com'] as $other) {
            self::assertNull($resolver->resolve(new EndpointContext($other, 'GET', $path)));
        }
        foreach (['123', 'a/b', '', 'a%2fb', '%252f', '%2561', '%00', '%2e.', '..', 'a%5Cb', '%zz'] as $id) {
            self::assertNull($resolver->resolve(new EndpointContext(self::HOST, 'GET', self::PATH . $id)));
        }
        foreach (['exception', 'header', 'inject', 'status'] as $id) {
            self::assertEquals(
                new EndpointResult(500, ['Cache-Control' => ['no-store']]),
                $resolver->resolve(new EndpointContext(self::HOST, 'GET', self::PATH . $id)),
            );
        }
    }

    public function testInclusiveLimitsAndHeaderNamesAcrossProfiles(): void
    {
        $parameter = new PathParameter('id', '[a-z]+');
        self::assertSame(str_repeat('a', 255), $parameter->decode(str_repeat('%61', 255)));
        $definition = $this->provider()->definition();
        self::assertTrue($definition->accepts(new EndpointResult(200, ['content-type' => ['text/plain']])));
        self::assertFalse($definition->accepts(new EndpointResult(200, [
            'Content-Type' => ['text/plain'],
            'content-type' => ['text/plain'],
        ])));

        foreach (ValidationProfile::cases() as $profile) {
            $resolver = new ServiceResolver([self::HOST => [$this->provider()]], $profile);
            $request = new EndpointContext(self::HOST . ':443', 'POST', self::PATH . 'a', body: 'Ł');
            self::assertSame('aŁ', $resolver->resolve($request)?->body);
            $oversized = new EndpointContext(self::HOST, 'POST', self::PATH . 'a', body: 'Łx');
            self::assertSame(413, $resolver->resolve($oversized)?->statusCode);
            self::assertNull($resolver->resolve(new EndpointContext(self::HOST . ':444', 'GET', self::PATH . 'a')));
        }
    }

    public function testBodyReaderIsBoundedAndDeferred(): void
    {
        $resolver = new ServiceResolver([self::HOST => [$this->provider()]]);
        $calls = [];
        $read = static function (int $limit) use (&$calls): string {
            $calls[] = $limit;

            return str_repeat('x', $limit);
        };
        $path = self::PATH . 'a';
        self::assertNull($resolver->resolve(new EndpointContext('https://other.example', 'POST', $path), $read));
        self::assertSame(405, $resolver->resolve(new EndpointContext(self::HOST, 'PUT', $path), $read)?->statusCode);
        self::assertSame(413, $resolver->resolve(new EndpointContext(self::HOST, 'POST', $path), $read)?->statusCode);
        self::assertSame([3], $calls);
    }

    public function testPermissivePatternsCannotBypassSegmentChecks(): void
    {
        $path = new ServicePath('cmp', [new PathParameter('key', '.*'), new PathParameter('id', '[0-9]+')]);
        self::assertSame(['key' => 'a-b', 'id' => '12'], $path->match('/.well-known/cmp/a%2Db/12'));
        self::assertNull($path->match('/.well-known/cmp/a/abc'));
        foreach (['.', '..', 'a..b', '%2F', '%5c', '%25', '%252f', '%00', '%0a', str_repeat('a', 256)] as $raw) {
            self::assertNull($path->match('/.well-known/cmp/' . $raw . '/12'));
        }

        $this->expectException(InvalidArgumentException::class);
        new ServicePath('cmp', [new PathParameter('key', '.*'), new PathParameter('key', '[0-9]+')]);
    }

    public function testProfilesKeepStructuralChecks(): void
    {
        $origin = 'http://backend:8080';
        $hosts = [$origin => [$this->provider()]];
        foreach ([ValidationProfile::Development, ValidationProfile::Testing] as $profile) {
            $resolver = new ServiceResolver($hosts, $profile);
            self::assertSame(200, $resolver->resolve(new EndpointContext($origin, 'GET', self::PATH . 'a'))?->statusCode);
            self::assertNull($resolver->resolve(new EndpointContext($origin, 'GET', self::PATH . '%2561')));
        }

        $this->expectException(InvalidArgumentException::class);
        new ServiceResolver($hosts);
    }

    private function provider(): ServiceProvider
    {
        return new class implements ServiceProvider {
            public function definition(): ServiceDefinition
            {
                return new ServiceDefinition(
                    new ServicePath('est', ['test', new PathParameter('id', '[a-z]+')]),
                    ['GET', 'HEAD', 'POST'],
                    [200, 201],
                    ['Content-Type'],
                    2,
                );
            }

            /** @param array<string, string> $parameters */
            public function handle(EndpointContext $request, array $parameters): EndpointResult
            {
                return match ($parameters['id']) {
                    'exception' => throw new RuntimeException('secret'),
                    'header' => new EndpointResult(200, ['Set-Cookie' => ['secret']]),
                    'inject' => new EndpointResult(200, ['Content-Type' => ["text/plain\r\nsecret"]]),
                    'status' => new EndpointResult(302),
                    default => new EndpointResult(
                        $request->method === 'POST' ? 201 : 200,
                        ['Content-Type' => ['application/octet-stream']],
                        $parameters['id'] . ($request->headers['x-test'][0] ?? '') . $request->body,
                    ),
                };
            }
        };
    }
}
