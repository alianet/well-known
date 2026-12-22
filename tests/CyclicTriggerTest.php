<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\CyclicTrigger;
use Alianet\WellKnown\Http\CyclicTriggerHandler;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\ServiceResolver;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CyclicTriggerTest extends TestCase
{
    private const string PATH = '/.well-known/cyclic-trigger/go';
    private const array JSON = ['Content-Type' => ['application/json']];

    public function testDispatch(): void
    {
        foreach (ValidationProfile::cases() as $profile) {
            $origin = 'http://localhost:8080';
            $handler = $this->createMock(CyclicTriggerHandler::class);
            $handler->expects(self::once())->method('trigger')->with($origin);
            $resolver = new ServiceResolver([$origin => [new CyclicTrigger($handler)]], $profile);
            $request = new EndpointContext($origin, 'POST', self::PATH, headers: self::JSON, body: '{}');
            self::assertNull((new ServiceResolver())->resolve($request));
            foreach (['http://localhost', 'https://localhost:8080', 'http://[::1]:8080'] as $other) {
                self::assertNull($resolver->resolve(new EndpointContext($other, 'POST', self::PATH, headers: self::JSON, body: '{}')));
            }
            foreach (['', '/GO', '/go/', '/%67o', '/go/more'] as $tail) {
                self::assertNull($resolver->resolve(new EndpointContext($origin, 'POST', '/.well-known/cyclic-trigger' . $tail)));
            }
            foreach (['GET', 'HEAD', 'PUT', 'OPTIONS'] as $method) {
                $response = $resolver->resolve(new EndpointContext($origin, $method, self::PATH));
                self::assertSame(405, $response?->statusCode);
                self::assertSame(['POST'], $response->headers['Allow']);
            }
            $response = $resolver->resolve($request);
            self::assertSame(200, $response?->statusCode);
            self::assertSame('{}', $response->body);
            self::assertSame(['application/json'], $response->headers['Content-Type']);
            self::assertSame(['no-store'], $response->headers['Cache-Control']);
        }
    }

    public function testInvalidInputCannotActivateWork(): void
    {
        $origin = 'https://jobs.example';
        $handler = $this->createMock(CyclicTriggerHandler::class);
        $handler->expects(self::never())->method('trigger');
        $resolver = new ServiceResolver([$origin => [new CyclicTrigger($handler)]]);
        $requests = [];
        foreach (['', '[]', '{ }', '{"job":1}', "{}\n", "{}\0", '-----BEGIN PRIVATE KEY-----', str_repeat('x', 1024)] as $body) {
            $requests[] = new EndpointContext($origin, 'POST', self::PATH, headers: self::JSON, body: $body);
        }
        foreach ([[], ['Content-Type' => ['text/plain']], self::JSON + ['content-type' => ['application/json']]] as $headers) {
            $requests[] = new EndpointContext($origin, 'POST', self::PATH, headers: $headers, body: '{}');
        }
        $requests[] = new EndpointContext($origin, 'POST', self::PATH, 'job=1', self::JSON, '{}');
        foreach ($requests as $request) {
            $response = $resolver->resolve($request);
            self::assertSame(200, $response?->statusCode);
            self::assertSame('{"fault":"Invalid trigger request."}', $response->body);
        }
        $request = new EndpointContext($origin, 'POST', self::PATH, headers: self::JSON);
        self::assertSame(413, $resolver->resolve($request, static fn(int $limit): string => str_repeat('x', $limit))?->statusCode);
    }

    public function testApplicationFailureIsRedacted(): void
    {
        $origin = 'https://jobs.example';
        $handler = $this->createMock(CyclicTriggerHandler::class);
        $handler->expects(self::once())->method('trigger')->willThrowException(new RuntimeException("secret\n-----BEGIN PRIVATE KEY-----"));
        $resolver = new ServiceResolver([$origin => [new CyclicTrigger($handler)]]);
        $headers = ['content-type' => ['Application/JSON; charset=UTF-8']];
        $response = $resolver->resolve(new EndpointContext($origin, 'POST', self::PATH, headers: $headers, body: '{}'));
        self::assertSame(200, $response?->statusCode);
        self::assertSame('{"fault":"Trigger unavailable."}', $response->body);
    }
}
