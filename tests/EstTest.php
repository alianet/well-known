<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResult;
use Alianet\WellKnown\Http\Est;
use Alianet\WellKnown\Http\EstHandler;
use Alianet\WellKnown\Http\ServiceResolver;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class EstTest extends TestCase
{
    private const string HOST = 'https://ca.example';
    private const string BASE = '/.well-known/est/';
    private const array TYPE = ['content-type' => ['Application/PKCS10']];

    public function testDispatch(): void
    {
        $handler = $this->createMock(EstHandler::class);
        $handler->expects(self::once())->method('handle')->with(
            self::callback(static fn(EndpointContext $context): bool => $context->headers['Authorization'] === ['Bearer sensor']),
            'devices',
            'simpleenroll',
        )->willReturn(new EndpointResult(200, body: 'MAA='));
        $resolver = new ServiceResolver([self::HOST => Est::providers($handler, ['devices'])]);
        $path = self::BASE . 'devices/simpleenroll';
        $headers = self::TYPE + ['Authorization' => ['Bearer sensor'], 'Content-Transfer-Encoding' => ['binary']];
        $request = new EndpointContext(self::HOST, 'POST', $path, headers: $headers, body: "MA\r\n A=\t");
        self::assertNull((new ServiceResolver())->resolve($request));
        self::assertNull($resolver->resolve(new EndpointContext('https://ca.example:444', 'POST', $path)));
        $result = $resolver->resolve($request);
        self::assertSame('MAA=', $result?->body);
        self::assertSame(['application/pkcs7-mime; smime-type=certs-only'], $result->headers['Content-Type']);
        self::assertStringNotContainsString('sensor', serialize($result));
        foreach (['', 'devices', 'other/cacerts', 'cacerts/csrattrs', 'devices/%63acerts', 'serverkeygen'] as $suffix) {
            self::assertNull($resolver->resolve(new EndpointContext(self::HOST, 'GET', self::BASE . $suffix)));
        }
        foreach (['GET', 'HEAD', 'DELETE'] as $method) {
            $error = $resolver->resolve(new EndpointContext(self::HOST, $method, $path));
            self::assertSame(405, $error?->statusCode);
            self::assertSame(['POST'], $error->headers['Allow']);
        }
        foreach ([[], self::TYPE + ['Content-Type' => ['application/pkcs10']], ['Content-Type' => ["application/pkcs10\r"]]] as $types) {
            self::assertSame(415, $resolver->resolve(new EndpointContext(self::HOST, 'POST', $path, headers: $types))?->statusCode);
        }
        foreach (['', '!', 'MAA', "MAA=\0", base64_encode('-----BEGIN PRIVATE KEY-----')] as $body) {
            self::assertSame(400, $resolver->resolve(new EndpointContext(self::HOST, 'POST', $path, headers: self::TYPE, body: $body))?->statusCode);
        }
    }

    public function testResponses(): void
    {
        $max = str_repeat('A', Est::MAX_BYTES);
        $ok = new EndpointResult(200, body: $max);
        self::assertSame($max, self::dispatch($ok, $max)->body);
        self::assertSame(413, self::dispatch($ok, $max . 'A')->statusCode);
        self::assertSame(['application/pkcs7-mime'], self::dispatch($ok, '', 'GET', 'cacerts')->headers['Content-Type']);
        self::assertSame(['application/csrattrs'], self::dispatch($ok, '', 'GET', 'csrattrs')->headers['Content-Type']);
        self::assertSame('', self::dispatch($ok, '', 'HEAD', 'cacerts')->body);
        self::assertSame(405, self::dispatch($ok, '', 'POST', 'csrattrs')->statusCode);
        self::assertSame(413, self::dispatch($ok, 'a', 'GET', 'cacerts')->statusCode);
        self::assertSame(204, self::dispatch(new EndpointResult(204), '', 'GET', 'csrattrs')->statusCode);
        self::assertSame(202, self::dispatch(new EndpointResult(202, ['Retry-After' => ['60']]))->statusCode);
        self::assertSame(401, self::dispatch(new EndpointResult(401, ['WWW-Authenticate' => ['Basic realm="CA"']]))->statusCode);
        foreach ([
            new EndpointResult(200, body: $max . 'AAAA'), new EndpointResult(204), new EndpointResult(202),
            new EndpointResult(200, body: base64_encode('-----BEGIN PRIVATE KEY-----')),
            new EndpointResult(401, ['WWW-Authenticate' => ["Basic x\r"]]), new EndpointResult(403, body: 'secret'),
            new EndpointResult(200, ['Set-Cookie' => ['x']], 'MAA='),
        ] as $invalid) {
            $error = self::dispatch($invalid);
            self::assertSame(500, $error->statusCode);
            self::assertSame('Unable to process enrollment.', $error->body);
            self::assertSame(['text/plain'], $error->headers['Content-Type']);
        }
    }

    public function testLabels(): void
    {
        foreach (['cacerts', 'simpleenroll', 'simplereenroll', 'csrattrs', 'fullcmc', 'serverkeygen', 'CACERTS', "a\n", '..', 'a/b', str_repeat('b', 65)] as $label) {
            try {
                Est::paths([$label]);
                self::fail('Accepted invalid CA label.');
            } catch (InvalidArgumentException $exception) {
                self::assertStringNotContainsString("\n", $exception->getMessage());
            }
        }
        self::assertCount(260, Est::paths(array_map('strval', range(1, 64))));
        $this->expectException(InvalidArgumentException::class);
        Est::paths(['a', 'a']);
    }

    public function testTransport(): void
    {
        $origin = 'http://[::1]:8080';
        $services = [$origin => Est::redirects($origin, self::HOST)];
        foreach ([ValidationProfile::Development, ValidationProfile::Testing] as $profile) {
            $resolver = new ServiceResolver($services, $profile);
            $result = $resolver->resolve(new EndpointContext($origin, 'GET', self::BASE . 'cacerts', 'secret'));
            self::assertSame(307, $result?->statusCode);
            self::assertSame([self::HOST . self::BASE . 'cacerts'], $result->headers['Location']);
        }
        $this->expectException(InvalidArgumentException::class);
        new ServiceResolver($services);
    }

    private static function dispatch(EndpointResult $response, string $body = 'MAA=', string $method = 'POST', string $operation = 'simplereenroll'): EndpointResult
    {
        $handler = self::createStub(EstHandler::class);
        $handler->method('handle')->willReturn($response);
        $resolver = new ServiceResolver([self::HOST => Est::providers($handler)]);
        $result = $resolver->resolve(new EndpointContext(self::HOST, $method, self::BASE . $operation, headers: self::TYPE, body: $body));
        self::assertNotNull($result);

        return $result;
    }
}
