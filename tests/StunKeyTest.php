<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\Origin;
use Alianet\WellKnown\Http\ServiceResolver;
use Alianet\WellKnown\Http\StunKey;
use Alianet\WellKnown\Http\StunKeyHandler;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class StunKeyTest extends TestCase
{
    private const string PATH = '/.well-known/stun-key';
    private const string HOST = 'https://as.example:8443';
    private const string QUERY = 'name=turn1%40example.com&service=stun';

    public function testAuthorizationAndTransport(): void
    {
        $handler = $this->createMock(StunKeyHandler::class);
        $handler->expects(self::exactly(2))->method('authorizeClientCertificate')
            ->with(Origin::fromString(self::HOST), 'stun', 'turn1@example.com')->willReturn(false, true);
        $handler->expects(self::never())->method('issue');
        $provider = new StunKey($handler);
        $get = new EndpointContext(self::HOST, 'GET', self::PATH, self::QUERY, ['X-SSL-Client-Verify' => ['SUCCESS']]);
        self::assertNull((new ServiceResolver())->resolve($get));
        $resolver = new ServiceResolver([self::HOST => [$provider]]);
        self::assertSame(403, $resolver->resolve($get)?->statusCode);
        self::assertSame('', $resolver->resolve(new EndpointContext(self::HOST, 'HEAD', self::PATH, self::QUERY))?->body);
        self::assertNull($resolver->resolve(new EndpointContext('https://as.example', 'GET', self::PATH, self::QUERY)));
        self::assertNull($resolver->resolve(new EndpointContext(self::HOST, 'GET', self::PATH . '/', self::QUERY)));
        foreach (ValidationProfile::cases() as $profile) {
            $http = 'http://localhost:9000';
            self::assertNotNull(StunKey::originIssue(Origin::fromString($http), $profile));
            if ($profile === ValidationProfile::Strict) {
                continue;
            }
            $local = new ServiceResolver([$http => [$provider]], $profile);
            self::assertSame(403, $local->resolve(new EndpointContext($http, 'GET', self::PATH, self::QUERY))?->statusCode);
        }
        $this->expectException(InvalidArgumentException::class);
        new ServiceResolver(['http://localhost' => [$provider]]);
    }

    public function testHandlerFailureIsRedacted(): void
    {
        $handler = self::createStub(StunKeyHandler::class);
        $handler->method('authorizeClientCertificate')->willReturn(true);
        $handler->method('issue')->willThrowException(new RuntimeException('sensitive material'));
        $resolver = new ServiceResolver([self::HOST => [new StunKey($handler)]]);
        $result = $resolver->resolve(new EndpointContext(self::HOST, 'GET', self::PATH, self::QUERY));
        self::assertSame(500, $result?->statusCode);
        self::assertSame('', $result->body);
        self::assertSame(['Cache-Control' => ['no-store']], $result->headers);
    }

    public function testRequestLimits(): void
    {
        $handler = $this->createMock(StunKeyHandler::class);
        $handler->expects(self::never())->method('authorizeClientCertificate');
        $resolver = new ServiceResolver([self::HOST => [new StunKey($handler)]]);
        foreach (['', 'service=stun', 'service=x&name=a', 'name=a&name=b', 'service=turn&name=', self::QUERY . '&name=b',
            'service=stun&name=%00', 'service=stun&name=%xy', 'service=stun&name=' . str_repeat('a', 256), str_repeat('a', 1025)] as $query) {
            self::assertSame(400, $resolver->resolve(new EndpointContext(self::HOST, 'GET', self::PATH, $query))?->statusCode);
        }
        self::assertSame(413, $resolver->resolve(new EndpointContext(self::HOST, 'GET', self::PATH, self::QUERY, body: 'x'))?->statusCode);
        $post = $resolver->resolve(new EndpointContext(self::HOST, 'POST', self::PATH));
        self::assertSame(405, $post?->statusCode);
        self::assertSame(['GET, HEAD'], $post->headers['Allow']);
    }

    public function testOnlyValidatedMaterialLeavesTheResolver(): void
    {
        $handler = self::createStub(StunKeyHandler::class);
        $handler->method('authorizeClientCertificate')->willReturn(true);
        $valid = ['key' => str_repeat("\xff", 32), 'exp' => time() + 300, 'kid' => str_repeat('a', 128)];
        $handler->method('issue')->willReturn(
            $valid,
            ['key' => 'short'] + $valid,
            ['exp' => time()] + $valid,
            ['kid' => "bad\n"] + $valid,
            ['key' => str_pad('-----BEGIN PRIVATE KEY-----', 32)] + $valid
        );
        $resolver = new ServiceResolver([self::HOST => [new StunKey($handler)]]);
        $request = new EndpointContext(self::HOST, 'GET', self::PATH, 'service=turn&name=' . str_repeat('a', 255));
        $result = $resolver->resolve($request);
        self::assertSame(200, $result?->statusCode);
        self::assertSame(['application/json'], $result->headers['Content-Type']);
        self::assertSame(['private, no-store'], $result->headers['Cache-Control']);
        self::assertSame(
            ['k' => str_repeat('_', 42) . '8', 'exp' => $valid['exp'], 'kid' => $valid['kid'], 'enc' => 'A256GCM'],
            json_decode($result->body, true, flags: \JSON_THROW_ON_ERROR)
        );
        for ($index = 0; $index < 4; ++$index) {
            $error = $resolver->resolve($request);
            self::assertSame(500, $error?->statusCode);
            self::assertSame('', $error->body);
        }
    }
}
