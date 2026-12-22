<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Cmp;
use Alianet\WellKnown\Http\CmpHandler;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResult;
use Alianet\WellKnown\Http\ServiceResolver;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class CmpTest extends TestCase
{
    private const string HOST = 'http://localhost:8080';
    private const array TYPE = ['content-type' => ['Application/PKIXCMP']];

    public function testDispatch(): void
    {
        $handler = $this->createMock(CmpHandler::class);
        $handler->method('handle')->willReturnCallback(
            static fn(EndpointContext $request, ?string $profile, ?string $operation): EndpointResult
                => new EndpointResult(200, body: $profile . ':' . $operation . $request->body),
        );
        foreach (ValidationProfile::cases() as $mode) {
            $resolver = new ServiceResolver([self::HOST => Cmp::providers($handler, ['ca-1'])], $mode);
            self::assertCount(22, iterator_to_array($resolver->routes()));
            foreach (['' => ':', '/pkcs10' => ':pkcs10', '/p/ca-1' => 'ca-1:', '/p/ca-1/getcrls' => 'ca-1:getcrls'] as $path => $prefix) {
                $request = self::post($path);
                $result = $resolver->resolve($request);
                self::assertSame(200, $result?->statusCode);
                self::assertSame($prefix . "\0\xff", $result->body);
                self::assertSame(['application/pkixcmp'], $result->headers['Content-Type']);
                self::assertSame(['no-store'], $result->headers['Cache-Control']);
                self::assertNull((new ServiceResolver())->resolve($request));
            }
            foreach (['/p/other', '/p/ca-1/cr', '/p/ca%2D1', '/p', '/ir', '/unknown', '/p/../pkcs10'] as $path) {
                self::assertNull($resolver->resolve(self::post($path)));
            }
            self::assertNull($resolver->resolve(new EndpointContext('https://localhost:8080', 'POST', Cmp::BASE)));
        }
    }

    public function testRejectionsBeforeDispatch(): void
    {
        $handler = $this->createMock(CmpHandler::class);
        $handler->expects(self::never())->method('handle');
        $resolver = new ServiceResolver([self::HOST => Cmp::providers($handler)]);
        foreach (['GET', 'HEAD', 'PUT'] as $method) {
            $result = $resolver->resolve(new EndpointContext(self::HOST, $method, Cmp::BASE));
            self::assertSame(405, $result?->statusCode);
            self::assertSame(['POST'], $result->headers['Allow']);
        }
        foreach ([[], ['text/plain'], [Cmp::MEDIA_TYPE, Cmp::MEDIA_TYPE], [Cmp::MEDIA_TYPE . "\r"]] as $types) {
            $request = new EndpointContext(self::HOST, 'POST', Cmp::BASE, headers: ['Content-Type' => $types], body: 'x');
            self::assertSame(415, $resolver->resolve($request)?->statusCode);
        }
        foreach (['', '-----BEGIN PRIVATE KEY-----'] as $body) {
            self::assertSame(400, $resolver->resolve(self::post(body: $body))?->statusCode);
        }
        self::assertSame(413, $resolver->resolve(self::post(), static fn(int $limit): string => str_repeat('x', $limit))?->statusCode);
    }

    public function testResponsePolicy(): void
    {
        $max = str_repeat("\0", Cmp::MAX_BYTES);
        foreach ([
            new EndpointResult(200, body: $max), new EndpointResult(201), new EndpointResult(202),
            new EndpointResult(400, body: "\0\xff"), new EndpointResult(503, body: "\0\xfe"),
        ] as $reply) {
            $result = self::reply($reply, $max);
            self::assertSame($reply->statusCode, $result->statusCode);
            self::assertSame($reply->body, $result->body);
            self::assertSame($reply->body !== '', isset($result->headers['Content-Type']));
        }
        foreach ([
            new EndpointResult(200), new EndpointResult(202, body: 'x'), new EndpointResult(204),
            new EndpointResult(200, body: $max . 'x'), new EndpointResult(200, body: '-----BEGIN PRIVATE KEY-----'),
            new EndpointResult(400, ['Location' => ["x\n"]]),
        ] as $reply) {
            $error = self::reply($reply, 'x');
            self::assertSame(500, $error->statusCode);
            self::assertSame('', $error->body);
        }
    }

    public function testRedirectsAndInvalidLabels(): void
    {
        $resolver = new ServiceResolver([self::HOST => Cmp::redirects(self::HOST, 'https://ca.example', ['a'])]);
        $result = $resolver->resolve(self::post('/p/a/nested'));
        self::assertSame(307, $result?->statusCode);
        self::assertSame(['https://ca.example/.well-known/cmp/p/a/nested'], $result->headers['Location']);
        foreach ([['a', 'a'], ['a/b'], ["a\n"], ['..'], [str_repeat('x', 65)], [1], 'bad'] as $profiles) {
            try {
                Cmp::paths($profiles);
                self::fail('Invalid profile accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertNotSame('', $exception->getMessage());
            }
        }
        self::assertCount(715, Cmp::paths(array_map('strval', range(1, 64))));
        $this->expectException(InvalidArgumentException::class);
        Cmp::redirects('https://ca.example', 'https://CA.example:443');
    }

    private static function post(string $suffix = '', string $body = "\0\xff"): EndpointContext
    {
        return new EndpointContext(self::HOST, 'POST', Cmp::BASE . $suffix, headers: self::TYPE, body: $body);
    }

    private static function reply(EndpointResult $reply, string $body): EndpointResult
    {
        $handler = self::createStub(CmpHandler::class);
        $handler->method('handle')->willReturn($reply);
        $resolver = new ServiceResolver([self::HOST => Cmp::providers($handler)]);
        $result = $resolver->resolve(self::post(body: $body));
        self::assertNotNull($result);

        return $result;
    }
}
