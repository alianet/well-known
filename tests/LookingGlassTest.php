<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResult;
use Alianet\WellKnown\Http\LookingGlass;
use Alianet\WellKnown\Http\LookingGlassHandler;
use Alianet\WellKnown\Http\Origin;
use Alianet\WellKnown\Http\ServiceResolver;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class LookingGlassTest extends TestCase implements LookingGlassHandler
{
    private const string HOST = 'https://lg.example:8443';
    private const string BASE = LookingGlass::BASE . 'v1/';
    private const array TIME = ['performed_at' => '2026-01-01T10:11:12Z', 'runtime' => 0.1];
    /**
     * @var array<string, mixed>|null
     */
    private ?array $reply = null;
    /**
     * @var list<mixed>
     */
    private array $calls = [];

    /**
     * @param array<string, int|string> $parameters
     * @return array<string, mixed>
     */
    public function handle(Origin $origin, string $command, array $parameters): array
    {
        $this->calls[] = [$origin->canonical(), $command, $parameters];

        return $this->reply ?? ['status' => 'success', 'data' => self::TIME + match ($command) {
            'routers' => ['routers' => ['r1.example']],
            'routers/{number}' => ['name' => 'r1.example', 'id' => 0],
            'cmd' => ['commands' => [['href' => self::HOST . self::BASE . 'ping', 'command' => 'ping', 'description' => 'Echo', 'arguments' => '{host}']]],
            default => ['output' => []],
        }];
    }

    public function testDispatch(): void
    {
        $resolver = new ServiceResolver([self::HOST => LookingGlass::providers($this)]);
        $path = self::BASE . 'PING/2001:DB8::35';
        $request = new EndpointContext(self::HOST, 'GET', $path, 'PROTOCOL=2,1&router=R1&VRF=Blue&random=X&runtime=0&format=application%2Fyang,text/plain');
        self::assertNull((new ServiceResolver())->resolve($request));
        $response = $resolver->resolve($request);
        self::assertSame(200, $response?->statusCode);
        self::assertSame(['application/json'], $response->headers['Content-Type']);
        self::assertSame(['no-store'], $response->headers['Cache-Control']);
        self::assertSame([self::HOST, 'ping', [
            'host' => '2001:db8::35', 'protocol' => '2,1', 'router' => 'r1', 'vrf' => 'blue', 'runtime' => 0, 'format' => 'application/yang,text/plain',
        ]], $this->calls[0]);
        foreach (['ping/a.example', 'traceroute/192.0.2.1', 'show/route/::/0', 'show/route/192.0.2.1', 'show/bgp/summary',
            'show/bgp/192.0.2.0/32', 'show/bgp/::1', 'show/bgp/neighbors/::1', 'routers', 'routers/0', 'cmd'] as $operation) {
            self::assertSame(200, $resolver->resolve(new EndpointContext(self::HOST, 'GET', self::BASE . $operation))?->statusCode, $operation);
        }
        self::assertSame([self::HOST, 'ping', ['host' => 'a.example', 'routerindex' => 0, 'protocol' => '1,1', 'runtime' => 30, 'format' => 'text/plain']], $this->calls[1]);
        self::assertSame('', $resolver->resolve(new EndpointContext(self::HOST, 'HEAD', $path))?->body);
        $post = $resolver->resolve(new EndpointContext(self::HOST, 'POST', $path));
        self::assertSame(405, $post?->statusCode);
        self::assertSame(['GET, HEAD'], $post->headers['Allow']);
        self::assertSame(413, $resolver->resolve(new EndpointContext(self::HOST, 'GET', $path, body: 'x'))?->statusCode);
    }

    public function testNoDispatchForUnsafeInput(): void
    {
        $resolver = new ServiceResolver([self::HOST => LookingGlass::providers($this)]);
        foreach (['https://lg.example', 'https://another.example:8443'] as $origin) {
            self::assertNull($resolver->resolve(new EndpointContext($origin, 'GET', self::BASE . 'cmd')));
        }
        foreach (['exec', 'ping/-option', 'ping/x;id', 'ping/x%7Cid', 'ping/..', 'ping/%252F', 'show/ospf/database', 'routers/01', 'cmd/'] as $bad) {
            self::assertNull($resolver->resolve(new EndpointContext(self::HOST, 'GET', self::BASE . $bad)));
        }
        foreach (['show/route/::1/129', 'show/bgp/192.0.2.1/33', 'ping/999.0.0.1', 'show/route/abc'] as $bad) {
            self::assertSame(400, $resolver->resolve(new EndpointContext(self::HOST, 'GET', self::BASE . $bad))?->statusCode);
        }
        foreach (['router=x;id', 'vrf=%24%28id%29', 'router=%0a', 'random=x|id', 'runtime=-1', 'routerindex=0&router=r', 'protocol=65536', 'format=x', 'cmd=ping', 'vrf=a&VRF=b', str_repeat('a', 1025)] as $bad) {
            self::assertSame(400, $resolver->resolve(new EndpointContext(self::HOST, 'GET', self::BASE . 'cmd', $bad))?->statusCode);
        }
        self::assertSame([], $this->calls);
    }

    public function testResponsePolicy(): void
    {
        $resolver = new ServiceResolver([self::HOST => LookingGlass::providers($this)]);
        $request = new EndpointContext(self::HOST, 'GET', self::BASE . 'ping/localhost');
        $this->reply = ['status' => 'fail', 'data' => self::TIME];
        self::assertSame(200, $resolver->resolve($request)?->statusCode);
        foreach ([400, 500, 502, 504] as $code) {
            $this->reply = ['status' => 'error', 'message' => 'Unavailable', 'code' => $code];
            self::assertReplyStatus($code, $resolver->resolve($request));
        }
        foreach ([[], ['status' => 'success'], ['status' => 'error'], ['status' => 'fail', 'data' => ['runtime' => -1] + self::TIME],
            ['status' => 'success', 'data' => ['performed_at' => '2026-02-31T10:11:12Z'] + self::TIME]] as $reply) {
            $this->reply = $reply;
            self::assertReplyStatus(500, $resolver->resolve($request));
        }
        foreach (["\0", '-----BEGIN PRIVATE KEY-----', str_repeat('a', LookingGlass::MAX_BYTES)] as $bad) {
            $this->reply = ['status' => 'success', 'data' => self::TIME + ['output' => $bad]];
            $result = $resolver->resolve($request);
            self::assertSame(500, $result->statusCode);
            self::assertStringNotContainsString($bad, $result->body);
        }
        $this->reply = ['status' => 'success', 'data' => self::TIME];
        foreach (['cmd', 'routers', 'routers/0'] as $operation) {
            self::assertSame(500, $resolver->resolve(new EndpointContext(self::HOST, 'GET', self::BASE . $operation))?->statusCode);
        }
    }

    public function testBoundariesAndAmbiguousSelectors(): void
    {
        $resolver = new ServiceResolver([self::HOST => LookingGlass::providers($this)]);
        $request = new EndpointContext(self::HOST, 'GET', self::BASE . 'show/route/::1/128');
        $empty = ['status' => 'success', 'data' => self::TIME + ['output' => '']];
        $length = LookingGlass::MAX_BYTES - \strlen(json_encode($empty, \JSON_THROW_ON_ERROR));
        $this->reply = ['status' => 'success', 'data' => self::TIME + ['output' => str_repeat('x', $length)]];
        $result = $resolver->resolve($request);
        self::assertNotNull($result);
        self::assertSame(LookingGlass::MAX_BYTES, \strlen($result->body));
        foreach (['router=other', 'routerindex=0'] as $query) {
            self::assertSame(400, $resolver->resolve(new EndpointContext(self::HOST, 'GET', self::BASE . 'routers/1', $query))?->statusCode);
        }
        self::assertCount(1, $this->calls);
    }

    public function testUnsafeRedirectBases(): void
    {
        foreach (['//other', 'https://other.example', '/.well-known/looking-glass', '/x/../y', '/x?bad', "/x\n", '/' . str_repeat('x', 256)] as $base) {
            try {
                LookingGlass::providers($base);
                self::fail('Unsafe redirect accepted.');
            } catch (InvalidArgumentException $exception) {
                self::assertStringContainsString('same-origin', $exception->getMessage());
            }
        }
    }

    public function testRedirectAndTransport(): void
    {
        $local = 'http://localhost:8000';
        $hosts = [$local => LookingGlass::providers('/diagnostics')];
        foreach ([ValidationProfile::Development, ValidationProfile::Testing] as $profile) {
            $resolver = new ServiceResolver($hosts, $profile);
            $result = $resolver->resolve(new EndpointContext($local, 'GET', self::BASE . 'ping/::1', 'random=x&protocol=2'));
            self::assertSame(307, $result?->statusCode);
            self::assertSame(['/diagnostics/v1/ping/::1?protocol=2'], $result->headers['Location']);
        }
        $this->expectException(InvalidArgumentException::class);
        new ServiceResolver($hosts);
    }

    private static function assertReplyStatus(int $expected, ?EndpointResult $response): void
    {
        self::assertSame($expected, $response?->statusCode);
    }
}
