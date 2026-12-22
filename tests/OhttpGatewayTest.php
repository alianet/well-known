<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResult;
use Alianet\WellKnown\Http\OhttpGateway;
use Alianet\WellKnown\Http\OhttpGatewayHandler;
use Alianet\WellKnown\Http\Origin;
use Alianet\WellKnown\Http\ServiceResolver;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class OhttpGatewayTest extends TestCase implements OhttpGatewayHandler
{
    private const string HOST = 'https://gateway.example';
    private const string PATH = '/.well-known/ohttp-gateway';
    private const array GET = ['Accept' => ['text/plain, application/ohttp-keys;q=0.5']];
    private const array POST = ['Content-Type' => ['Message/OHTTP-Req']];
    private string $keys = "\x00\x29\x01\x00\x20" . '01234567890123456789012345678901' . "\x00\x04\x00\x01\x00\x01";
    private ?EndpointResult $reply = null;

    public function keyConfigurations(Origin $origin): string
    {
        return $this->keys;
    }

    public function encapsulateResponse(Origin $origin, string $request): EndpointResult
    {
        return $this->reply ?? new EndpointResult(200, body: strrev($request));
    }

    public function testExchange(): void
    {
        $request = new EndpointContext(self::HOST, 'GET', self::PATH, headers: self::GET);
        self::assertNull((new ServiceResolver())->resolve($request));
        foreach (ValidationProfile::cases() as $profile) {
            $host = $profile === ValidationProfile::Strict ? self::HOST : 'http://gateway:8080';
            $resolver = new ServiceResolver([$host => [new OhttpGateway($this)]], $profile);
            foreach (['GET', 'HEAD', 'POST'] as $method) {
                $post = $method === 'POST';
                $bytes = $post ? str_repeat("\0a", 524288) : '';
                $context = new EndpointContext($host, $method, self::PATH, headers: $post ? self::POST : self::GET, body: $bytes);
                $result = $resolver->resolve($context);
                self::assertNotNull($result);
                self::assertSame(200, $result->statusCode);
                self::assertSame([$post ? 'message/ohttp-res' : 'application/ohttp-keys'], $result->headers['Content-Type']);
                self::assertSame(['no-store'], $result->headers['Cache-Control']);
                self::assertSame($post ? strrev($bytes) : ($method === 'HEAD' ? '' : $this->keys), $result->body);
                $redirect = (new ServiceResolver([$host => [new OhttpGateway('/gateway')]], $profile))->resolve($context);
                self::assertNotNull($redirect);
                self::assertSame(307, $redirect->statusCode);
                self::assertSame(['/gateway'], $redirect->headers['Location']);
                self::assertSame(['no-store'], $redirect->headers['Cache-Control']);
            }
            self::assertNull($resolver->resolve(new EndpointContext('https://other.example', 'GET', self::PATH)));
            self::assertNull($resolver->resolve(new EndpointContext($host, 'GET', self::PATH . '/')));
        }
        $this->expectException(InvalidArgumentException::class);
        new ServiceResolver(['http://localhost' => [new OhttpGateway($this)]]);
    }

    public function testInvalidMessages(): void
    {
        $resolver = new ServiceResolver([self::HOST => [new OhttpGateway($this)]]);
        foreach ([
            ['GET', [], '', 406], ['HEAD', ['Accept' => ['application/ohttp-keys;q=0']], '', 406],
            ['GET', self::GET, 'x', 413], ['PUT', [], '', 405],
            ['POST', [], 'abcdefgh', 415], ['POST', ['Content-Type' => ['text/plain']], 'abcdefgh', 415],
            ['POST', self::POST + ['content-type' => ['message/ohttp-req']], 'abcdefgh', 415],
            ['POST', self::POST + ['Expect' => ['100-continue']], 'abcdefgh', 417],
            ['POST', self::POST + ['X' => ["a\rb"]], 'abcdefgh', 400],
            ['POST', self::POST, '1234567', 400], ['POST', self::POST, '-----BEGIN PRIVATE KEY-----', 400],
            ['POST', self::POST, str_repeat('x', 1048577), 413],
        ] as [$method, $headers, $body, $status]) {
            $result = $resolver->resolve(new EndpointContext(self::HOST, $method, self::PATH, headers: $headers, body: $body));
            self::assertNotNull($result);
            self::assertSame($status, $result->statusCode);
            self::assertSame(['no-store'], $result->headers['Cache-Control']);
            self::assertSame('', $result->body);
        }
    }

    public function testUnsafeOutput(): void
    {
        $resolver = new ServiceResolver([self::HOST => [new OhttpGateway($this)]]);
        foreach (['', $this->keys . "\0", "\xff\xffshort", '-----BEGIN PRIVATE KEY-----'] as $keys) {
            $this->keys = $keys;
            self::assertSame(500, $resolver->resolve(new EndpointContext(self::HOST, 'GET', self::PATH, headers: self::GET))?->statusCode);
        }
        $post = new EndpointContext(self::HOST, 'POST', self::PATH, headers: self::POST, body: 'abcdefgh');
        foreach ([
            new EndpointResult(200), new EndpointResult(200, ['Set-Cookie' => ['secret']], 'x'),
            new EndpointResult(400, body: 'secret'), new EndpointResult(200, body: '-----BEGIN PRIVATE KEY-----'),
            new EndpointResult(200, body: str_repeat('x', 1048577)), new EndpointResult(307),
        ] as $reply) {
            $this->reply = $reply;
            $result = $resolver->resolve($post);
            self::assertNotNull($result);
            self::assertSame(500, $result->statusCode);
            self::assertSame('', $result->body);
        }
        $this->reply = new EndpointResult(400);
        self::assertSame(400, $resolver->resolve($post)?->statusCode);
        $this->expectException(InvalidArgumentException::class);
        new OhttpGateway('https://gateway.example/path?secret=1');
    }
}
