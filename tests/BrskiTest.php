<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Brski;
use Alianet\WellKnown\Http\BrskiHandler;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResult;
use Alianet\WellKnown\Http\ServiceResolver;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class BrskiTest extends TestCase
{
    private const string HOST = 'https://registrar.example';
    private const string PREFIX = '/.well-known/brski/';
    private const string CMS = 'application/voucher-cms+json';

    public function testOperations(): void
    {
        $jws = 'application/voucher-jws+json';
        $jose = 'application/jose+json';
        $cert = 'application/pkcs7-mime; smime-type=certs-only';
        $status = '{"version":1,"status":false}';
        $json = 'application/json';
        self::assertCount(12, Brski::paths());
        foreach ([
            ['requestvoucher', self::CMS, "\x00\xff", self::CMS],
            ['requestvoucher', $jws, '{}', $jws],
            ['requestauditlog', self::CMS, 'cms', $json],
            ['enrollstatus', $json, $status, null],
            ['voucher_status', $json, $status, null],
            ['voucher_status', $jose, '{}', null],
            ['requestenroll', $jose, '{}', $cert],
            ['wrappedcacerts', '', '', $jose],
            ['tpvr', $json, '{"agent-signed-data":"YQ==","agent-provided-proximity-registrar-cert":"Yg=="}', $jws],
            ['tper', $json, '{"enroll-type":"enroll-generic-cert"}', $jose],
            ['svr', $jws, '{}', $jose],
            ['scac', $jose, '{}', null],
            ['ser', $cert, "\x00", $jose],
            ['qps', $jose, '{}', $jose],
        ] as [$op, $type, $body, $expected]) {
            $request = self::request($op, $type, $body, $type === '' ? 'GET' : 'POST');
            $handler = $this->createMock(BrskiHandler::class);
            $handler->expects(self::once())->method('handle')->with($op, $request)->willReturn(new EndpointResult(200, [], $expected === null ? '' : '{}'));
            $resolver = new ServiceResolver([self::HOST => Brski::providers($handler)]);
            $result = $resolver->resolve($request);
            self::assertSame(200, $result?->statusCode, $op);
            self::assertSame($expected, $result->headers['Content-Type'][0] ?? null);
            self::assertSame(['no-store'], $result->headers['Cache-Control']);
        }
    }

    public function testRejectedBeforeDispatch(): void
    {
        $handler = $this->createMock(BrskiHandler::class);
        $handler->expects(self::never())->method('handle');
        $resolver = new ServiceResolver([self::HOST => Brski::providers($handler)]);
        $op = 'requestvoucher';
        $request = self::request($op, self::CMS, 'cms');
        self::assertNull((new ServiceResolver())->resolve($request));
        self::assertNull($resolver->resolve(new EndpointContext(self::HOST . ':8080', 'POST', $request->path)));
        foreach (['', 'unknown', 'requestvoucher/', '%72equestvoucher', "requestvoucher\0"] as $path) {
            self::assertNull($resolver->resolve(self::request($path, self::CMS, 'x')));
        }
        foreach (['GET', 'HEAD', 'PUT'] as $method) {
            $error = $resolver->resolve(self::request($op, '', '', $method));
            self::assertSame(405, $error?->statusCode);
            self::assertSame(['POST'], $error->headers['Allow']);
        }
        foreach (['', 'application/json', self::CMS . "\r\n"] as $type) {
            self::assertSame(415, $resolver->resolve(self::request($op, $type, '{}'))?->statusCode);
        }
        foreach (['{}', '{"version":1,"Status":true}', '{"version":-1,"status":false}', 'null', '{"version":1,"status":0}'] as $body) {
            self::assertSame(400, $resolver->resolve(self::request('enrollstatus', 'application/json', $body))?->statusCode);
        }
        self::assertSame(413, $resolver->resolve($request, static fn(int $limit): string => str_repeat('a', $limit))?->statusCode);
        self::assertSame(400, $resolver->resolve(self::request($op, self::CMS, '-----BEGIN PRIVATE KEY-----'))?->statusCode);
    }

    public function testResponsePolicyAndProfiles(): void
    {
        $request = self::request('requestvoucher', self::CMS, str_repeat('x', Brski::MAX_BYTES));
        $handler = self::createStub(BrskiHandler::class);
        $handler->method('handle')->willReturn(
            new EndpointResult(200, [], '-----BEGIN PRIVATE KEY-----'),
            new EndpointResult(200, ['Content-Type' => ['text/html']], 'bad'),
            new EndpointResult(202, ['Retry-After' => ['60']]),
            new EndpointResult(200, [], '{}'),
        );
        $providers = Brski::providers($handler);
        $resolver = new ServiceResolver([self::HOST => $providers]);
        foreach ([500, 500, 202] as $status) {
            $result = $resolver->resolve($request);
            self::assertSame($status, $result?->statusCode);
            self::assertSame('', $result->body);
        }
        self::assertSame('', $resolver->resolve(self::request('wrappedcacerts', '', '', 'HEAD'))?->body);
        foreach ([ValidationProfile::Development, ValidationProfile::Testing] as $profile) {
            $local = new ServiceResolver(['http://docker:8080' => $providers], $profile);
            self::assertCount(12, iterator_to_array($local->routes()));
        }
        $this->expectException(InvalidArgumentException::class);
        new ServiceResolver(['http://docker:8080' => $providers]);
    }

    public function testDelegationIsLimitedToOneTrustedVoucherDestination(): void
    {
        foreach (['http://other.example', 'https://REGISTRAR.example:443', 'https://other.example/path', "https://other.example\n"] as $target) {
            try {
                Brski::redirect(self::HOST, $target);
                self::fail('Unsafe voucher redirect.');
            } catch (InvalidArgumentException $exception) {
                self::assertStringNotContainsString($target, $exception->getMessage());
            }
        }
        $resolver = new ServiceResolver([self::HOST => [Brski::redirect(self::HOST, 'https://other.example')]]);
        $request = self::request('requestvoucher', self::CMS, 'cms');
        self::assertSame(307, $resolver->resolve($request)?->statusCode);
        self::assertNull($resolver->resolve(self::request('requestauditlog', self::CMS, 'cms')));
        $duplicate = new EndpointContext(self::HOST, 'POST', $request->path, headers: [
            'Content-Type' => [self::CMS], 'content-type' => [self::CMS],
        ], body: 'cms');
        self::assertSame(415, $resolver->resolve($duplicate)?->statusCode);
    }

    public function testHandlerCannotPublishUnsafeResponses(): void
    {
        $handler = self::createStub(BrskiHandler::class);
        $handler->method('handle')->willReturn(
            new EndpointResult(307, ['Location' => ['https://other.example']]),
            new EndpointResult(202, ['Retry-After' => ["5\r\n"]]),
            new EndpointResult(200, [], str_repeat('x', Brski::MAX_BYTES + 1)),
            new EndpointResult(403, [], 'sensitive details'),
        );
        $resolver = new ServiceResolver([self::HOST => Brski::providers($handler)]);
        foreach ([500, 500, 500, 403] as $expected) {
            $result = $resolver->resolve(self::request('requestvoucher', self::CMS, 'cms'));
            self::assertSame($expected, $result?->statusCode);
            self::assertArrayNotHasKey('Location', $result->headers);
            self::assertStringNotContainsString('sensitive', $result->body);
        }
    }

    private static function request(string $op, string $type, string $body, string $method = 'POST'): EndpointContext
    {
        return new EndpointContext(self::HOST, $method, self::PREFIX . $op, headers: $type === '' ? [] : ['content-type' => [$type]], body: $body);
    }
}
