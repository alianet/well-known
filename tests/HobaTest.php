<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResult;
use Alianet\WellKnown\Http\Hoba;
use Alianet\WellKnown\Http\HobaHandler;
use Alianet\WellKnown\Http\ServiceResolver;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class HobaTest extends TestCase
{
    private const string HOST = 'https://auth.example';
    private const string BASE = '/.well-known/hoba/';
    private const array TYPE = ['content-type' => ['application/x-www-form-urlencoded; charset=UTF-8']];
    private const string PEM = "-----BEGIN PUBLIC KEY-----\r\nMAA=\r\n-----END PUBLIC KEY-----";

    public function testRegistration(): void
    {
        $handler = $this->createMock(HobaHandler::class);
        $fields = ['pub' => self::PEM, 'kidtype' => '1', 'kid' => 'YQ==', 'didtype' => '0', 'did' => 'My tablet'];
        $handler->expects(self::once())->method('handle')->with(self::anything(), 'register', $fields)
            ->willReturn(new EndpointResult(200, ['Hobareg' => ['regok']]));
        $resolver = new ServiceResolver([self::HOST => Hoba::providers($handler)]);
        $path = self::BASE . 'register';
        $request = new EndpointContext(self::HOST, 'POST', $path, headers: self::TYPE, body: http_build_query($fields));
        self::assertNull((new ServiceResolver())->resolve($request));
        self::assertSame(['regok'], $resolver->resolve($request)?->headers['Hobareg']);
        foreach ([[], self::TYPE + ['Content-Type' => ['text/plain']], ['Content-Type' => ["application/x-www-form-urlencoded\n"]]] as $headers) {
            self::assertSame(415, $resolver->resolve(new EndpointContext(self::HOST, 'POST', $path, headers: $headers))?->statusCode);
        }
        $form = 'pub=' . urlencode(self::PEM);
        foreach (['', 'kid=a', 'pub=-----BEGIN+PRIVATE+KEY-----', $form . '&%70ub=x', $form . '&did=%00', $form . '&did=%GG',
            $form . '&kid=+', $form . '&didtype=-1', $form . '&pub[]=x'] as $bad) {
            $result = $resolver->resolve(new EndpointContext(self::HOST, 'POST', $path, headers: self::TYPE, body: $bad));
            self::assertSame(400, $result?->statusCode);
            self::assertSame('', $result->body);
        }
        self::assertSame(413, $resolver->resolve(new EndpointContext(self::HOST, 'POST', $path, body: str_repeat('x', Hoba::MAX_FORM + 1)))?->statusCode);
    }

    public function testRegistrationResponsesAndLimit(): void
    {
        $handler = $this->createMock(HobaHandler::class);
        $handler->method('handle')->willReturnOnConsecutiveCalls(
            new EndpointResult(200, ['hobareg' => ['RegInWork']]),
            new EndpointResult(200),
            new EndpointResult(200, ['Hobareg' => ['regok', 'regok']]),
            new EndpointResult(200, ['Hobareg' => ["regok\n"]]),
            new EndpointResult(403, body: 'private'),
            new EndpointResult(403),
        );
        $resolver = new ServiceResolver([self::HOST => Hoba::providers($handler)]);
        $form = str_pad('pub=' . urlencode(self::PEM) . '&did=', Hoba::MAX_FORM, 'x');
        $request = new EndpointContext(self::HOST, 'POST', self::BASE . 'register', headers: self::TYPE, body: $form);
        foreach ([200, 500, 500, 500, 500, 403] as $status) {
            $result = $resolver->resolve($request);
            self::assertSame($status, $result?->statusCode);
            self::assertSame('', $result->body);
        }
    }

    public function testChallenges(): void
    {
        $handler = $this->createMock(HobaHandler::class);
        $max = str_repeat('A', Hoba::MAX_CHALLENGE);
        $handler->method('handle')->willReturnOnConsecutiveCalls(
            new EndpointResult(200, body: " YQ==\r\n"),
            new EndpointResult(200, body: $max),
            new EndpointResult(200, body: $max . 'AAAA'),
            new EndpointResult(200, body: 'a+/'),
            new EndpointResult(200, body: "AA\0"),
            new EndpointResult(200, body: base64_encode('-----BEGIN PRIVATE KEY-----')),
            new EndpointResult(200, ['Cache-Control' => ['public']], 'YQ'),
            new EndpointResult(200),
        );
        $resolver = new ServiceResolver([self::HOST => Hoba::providers($handler)]);
        $request = new EndpointContext(self::HOST, 'POST', self::BASE . 'getchal');
        $result = $resolver->resolve($request);
        self::assertSame('YQ==', $result?->body);
        self::assertSame(['no-store'], $result->headers['Cache-Control']);
        self::assertSame(['text/plain'], $result->headers['Content-Type']);
        self::assertSame($max, $resolver->resolve($request)?->body);
        for ($i = 0; $i < 6; ++$i) {
            self::assertChallengeError($resolver->resolve($request));
        }
    }

    public function testRoutesAndLogout(): void
    {
        $handler = $this->createMock(HobaHandler::class);
        $handler->expects(self::once())->method('handle')->with(self::anything(), 'logout', [])->willReturn(new EndpointResult(204));
        $resolver = new ServiceResolver([self::HOST => Hoba::providers($handler)]);
        foreach (['', 'unknown', '%6Cogout', 'logout/extra'] as $suffix) {
            self::assertNull($resolver->resolve(new EndpointContext(self::HOST, 'POST', self::BASE . $suffix)));
        }
        foreach (Hoba::paths() as $path) {
            self::assertNull($resolver->resolve(new EndpointContext(self::HOST . ':444', 'POST', $path->template)));
            foreach (['GET', 'HEAD', 'DELETE'] as $method) {
                $error = $resolver->resolve(new EndpointContext(self::HOST, $method, $path->template));
                self::assertSame(405, $error?->statusCode);
                self::assertSame(['POST'], $error->headers['Allow']);
            }
        }
        $logout = self::BASE . 'logout';
        self::assertSame(403, $resolver->resolve(new EndpointContext(self::HOST, 'POST', $logout))?->statusCode);
        foreach (['Basic x', 'HOBA result="=.Yg.Yw.ZA"', "HOBA result=YQ.Yg.Yw.ZA\r"] as $bad) {
            $request = new EndpointContext(self::HOST, 'POST', $logout, headers: ['Authorization' => [$bad]]);
            self::assertSame(403, $resolver->resolve($request)?->statusCode);
        }
        $auth = ['Authorization' => ['HOBA result="YQ.Yg.Yw.ZA"']];
        self::assertSame(204, $resolver->resolve(new EndpointContext(self::HOST, 'POST', $logout, headers: $auth))?->statusCode);
    }

    public function testDelegation(): void
    {
        foreach (['//other', 'https://other', '/.well-known/hoba', '/x?y', "/x\n", '/a/../b'] as $base) {
            try {
                Hoba::providers($base);
                self::fail('Unsafe destination.');
            } catch (InvalidArgumentException $exception) {
                self::assertStringContainsString('same-origin', $exception->getMessage());
            }
        }
        $origin = 'http://[::1]:8080';
        $hosts = [$origin => Hoba::providers('/auth')];
        foreach ([ValidationProfile::Development, ValidationProfile::Testing] as $profile) {
            $resolver = new ServiceResolver($hosts, $profile);
            $result = $resolver->resolve(new EndpointContext($origin, 'POST', self::BASE . 'getchal', 'ignored'));
            self::assertSame(307, $result?->statusCode);
            self::assertSame(['/auth/getchal'], $result->headers['Location']);
        }
        $this->expectException(InvalidArgumentException::class);
        new ServiceResolver($hosts);
    }

    private static function assertChallengeError(?EndpointResult $error): void
    {
        self::assertSame(500, $error?->statusCode);
        self::assertSame('', $error->body);
    }
}
