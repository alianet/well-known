<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\AppSpecific;
use Alianet\WellKnown\Http\AppSpecificFile;
use Alianet\WellKnown\Http\AppSpecificStore;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\Origin;
use Alianet\WellKnown\Http\ServiceResolver;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class AppSpecificTest extends TestCase
{
    private const HOST = 'https://client.example';
    private const PATH = '/.well-known/appspecific/com.example.json';

    public function testExactFilesAndPolicy(): void
    {
        $request = new EndpointContext(self::HOST, 'GET', self::PATH);
        self::assertNull((new ServiceResolver())->resolve($request));
        $service = AppSpecific::publish('com.example.json', new AppSpecificFile("{}\n", 'application/json'));
        $resolver = new ServiceResolver([self::HOST => [$service]]);
        $result = $resolver->resolve($request);
        self::assertSame("{}\n", $result?->body);
        self::assertSame(['application/json'], $result->headers['Content-Type']);
        self::assertSame(['no-store'], $result->headers['Cache-Control']);
        self::assertSame('', $resolver->resolve(new EndpointContext(self::HOST, 'HEAD', self::PATH))?->body);
        self::assertSame(405, $resolver->resolve(new EndpointContext(self::HOST, 'POST', self::PATH))?->statusCode);
        self::assertSame(413, $resolver->resolve(new EndpointContext(self::HOST, 'GET', self::PATH, body: 'x'))?->statusCode);
        foreach (['com.other', 'Com.example.json', 'com%2eexample.json', 'com.example.json/x', ''] as $name) {
            self::assertNull($resolver->resolve(new EndpointContext(self::HOST, 'GET', '/.well-known/appspecific/' . $name)));
        }
        foreach (['https://other.example', self::HOST . ':8443', 'http://client.example'] as $host) {
            self::assertNull($resolver->resolve(new EndpointContext($host, 'GET', self::PATH)));
        }
        foreach ([ValidationProfile::Development, ValidationProfile::Testing] as $profile) {
            $local = new ServiceResolver(['http://app:8080' => [$service]], $profile);
            self::assertSame(200, $local->resolve(new EndpointContext('http://app:8080', 'GET', self::PATH))?->statusCode);
        }
        $this->expectException(InvalidArgumentException::class);
        new ServiceResolver(['http://app:8080' => [$service]]);
    }

    public function testNamesAndResponseBounds(): void
    {
        $max = str_repeat(str_repeat('a', 63) . '.', 3) . str_repeat('b', 61);
        foreach ([$max, 'org.xn--bcher-kva.42.txt', 'a.b'] as $name) {
            self::assertSame([$name], AppSpecific::path($name)->segments);
        }
        foreach (['single', 'a/b.c', 'a..b', 'a.b.', 'a.B', 'a.-b', 'a.b-', 'a.b_c', 'a.ä', "a.b\n", str_repeat('x', 64) . '.b', $max . 'x'] as $name) {
            try {
                AppSpecific::path($name);
                self::fail('Accepted invalid name.');
            } catch (InvalidArgumentException $exception) {
                self::assertStringContainsString('reverse DNS', $exception->getMessage());
            }
        }
        $body = str_repeat('a', AppSpecificFile::MAX_BYTES);
        self::assertSame($body, (new AppSpecificFile($body))->body);
        foreach ([$body . 'x', "bad\0", "bad\x7f", '-----BEGIN RSA PRIVATE KEY-----'] as $bad) {
            try {
                new AppSpecificFile($bad);
                self::fail('Accepted unsafe file.');
            } catch (InvalidArgumentException $exception) {
                self::assertStringNotContainsString($bad, $exception->getMessage());
            }
        }
        $this->expectException(InvalidArgumentException::class);
        new AppSpecificFile('', "text/plain\r\nX: bad");
    }

    public function testStoreFailureAndRedirect(): void
    {
        $store = new class implements AppSpecificStore {
            public function lookup(Origin $origin, string $name): ?AppSpecificFile
            {
                return $origin->host === 'client.example' && $name === 'com.example.json' ? new AppSpecificFile("\0") : null;
            }
        };
        $service = AppSpecific::publish('com.example.json', $store);
        $resolver = new ServiceResolver([
            self::HOST => [$service],
            'https://missing.example' => [$service],
            'https://redirect.example' => [AppSpecific::redirect('com.example.json', 'https://redirect.example', self::HOST)],
        ]);
        $failure = $resolver->resolve(new EndpointContext(self::HOST, 'GET', self::PATH));
        self::assertSame(500, $failure?->statusCode);
        self::assertSame('', $failure->body);
        self::assertSame(404, $resolver->resolve(new EndpointContext('https://missing.example', 'GET', self::PATH))?->statusCode);
        $redirect = $resolver->resolve(new EndpointContext('https://redirect.example', 'GET', self::PATH, 'unused'));
        self::assertSame(302, $redirect?->statusCode);
        self::assertSame([self::HOST . self::PATH], $redirect->headers['Location']);
        $this->expectException(InvalidArgumentException::class);
        AppSpecific::redirect('com.example.json', self::HOST, self::HOST . ':443');
    }
}
