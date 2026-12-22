<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\IdpProxy;
use Alianet\WellKnown\Http\IdpProxyHandler;
use Alianet\WellKnown\Http\Origin;
use Alianet\WellKnown\Http\ServiceResolver;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class IdpProxyTest extends TestCase implements IdpProxyHandler
{
    private const string BASE = '/.well-known/idp-proxy/';
    private const string HOST = 'https://idp.example:8443';
    private ?string $body = 'void 0;';

    public function script(Origin $origin, string $protocol): ?string
    {
        return $protocol === '' ? 'void 1;' : $this->body;
    }

    public function testConfiguredProtocolsOnly(): void
    {
        $long = str_repeat('a', 252) . '.~Z';
        $providers = IdpProxy::providers($this, ['', 'default', $long]);
        foreach (ValidationProfile::cases() as $profile) {
            $host = $profile === ValidationProfile::Strict ? self::HOST : 'http://[::1]:8080';
            $resolver = new ServiceResolver([$host => $providers], $profile);
            $path = self::BASE . 'default';
            $request = new EndpointContext($host, 'GET', $path, 'q=unsafe', ['Cookie' => ['unsafe']]);
            self::assertNull((new ServiceResolver())->resolve($request));
            foreach (['https://other.example', 'https://idp.example'] as $other) {
                self::assertNull($resolver->resolve(new EndpointContext($other, 'GET', $path)));
            }
            foreach (['unknown', 'Default', 'a/b', '%64efault', '%2F', '%5c', '../default', 'default/'] as $invalid) {
                self::assertNull($resolver->resolve(new EndpointContext($host, 'GET', self::BASE . $invalid)));
            }
            self::assertNull($resolver->resolve(new EndpointContext($host, 'GET', rtrim(self::BASE, '/'))));
            self::assertSame('void 1;', $resolver->resolve(new EndpointContext($host, 'GET', self::BASE))?->body);
            self::assertSame(200, $resolver->resolve(new EndpointContext($host, 'GET', self::BASE . $long))?->statusCode);
            $get = $resolver->resolve($request);
            self::assertSame(200, $get?->statusCode);
            self::assertSame('void 0;', $get->body);
            self::assertSame(['text/javascript'], $get->headers['Content-Type']);
            self::assertSame(['no-store'], $get->headers['Cache-Control']);
            self::assertSame(['nosniff'], $get->headers['X-Content-Type-Options']);
            $head = $resolver->resolve(new EndpointContext($host, 'HEAD', $path));
            self::assertSame('', $head?->body);
            self::assertSame($get->headers, $head->headers);
            $post = $resolver->resolve(new EndpointContext($host, 'POST', $path));
            self::assertSame(405, $post?->statusCode);
            self::assertSame(['GET, HEAD'], $post->headers['Allow']);
            self::assertSame(413, $resolver->resolve(new EndpointContext($host, 'GET', $path, body: 'x'))?->statusCode);
        }
        $this->expectException(InvalidArgumentException::class);
        new ServiceResolver(['http://localhost' => $providers]);
    }

    public function testScriptLimits(): void
    {
        $resolver = new ServiceResolver([self::HOST => IdpProxy::providers($this)]);
        $request = new EndpointContext(self::HOST, 'GET', self::BASE . 'default');
        $this->body = str_repeat('x', IdpProxy::MAX_BYTES);
        self::assertSame($this->body, $resolver->resolve($request)?->body);
        foreach ([$this->body . 'x', null, '', ' ', "unsafe\0", "\xff", '-----BEGIN RSA PRIVATE KEY-----'] as $body) {
            $this->body = $body;
            $result = $resolver->resolve($request);
            self::assertSame($body === null ? 404 : 500, $result->statusCode);
            self::assertSame('', $result->body);
        }
    }

    public function testProtocolConfiguration(): void
    {
        self::assertCount(64, IdpProxy::paths(array_map('strval', range(1, 64))));
        foreach ([[], null, 'x', [1], ['a', 'a'], array_fill(0, 65, 'x'), [str_repeat('a', 256)], ['.'], ['..'], ['a/b'], ['a\\b'], ['%2f'], ['x?y'], ['x#y'], ["x\n"], ['a+b']] as $invalid) {
            try {
                IdpProxy::paths($invalid);
                self::fail('Accepted invalid protocols.');
            } catch (InvalidArgumentException $exception) {
                self::assertStringContainsString('IdP', $exception->getMessage());
            }
        }
    }

    public function testFixedRedirect(): void
    {
        $target = 'https://scripts.example/proxy.js';
        $resolver = new ServiceResolver([self::HOST => IdpProxy::providers($target)]);
        $result = $resolver->resolve(new EndpointContext(self::HOST, 'GET', self::BASE . 'default', 'evil=1'));
        self::assertSame(307, $result?->statusCode);
        self::assertSame([$target], $result->headers['Location']);
        self::assertSame('', $result->body);
        foreach (['/relative', '//other', 'http://other', 'https://user@other', $target . "\n", $target . '/../x'] as $bad) {
            try {
                IdpProxy::providers($bad);
                self::fail('Accepted invalid target.');
            } catch (InvalidArgumentException $exception) {
                self::assertStringContainsString('HTTPS', $exception->getMessage());
            }
        }
    }
}
