<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\AcmeChallenge;
use Alianet\WellKnown\Http\AcmeChallengeStore;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\Origin;
use Alianet\WellKnown\Http\ServiceResolver;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class AcmeChallengeTest extends TestCase
{
    private const PREFIX = '/.well-known/acme-challenge/';
    private const HOST = 'http://example.org';

    public function testLookupAndIsolation(): void
    {
        $store = new class implements AcmeChallengeStore {
            public function lookup(Origin $origin, string $token): ?string
            {
                return $origin->canonical() === 'http://example.org' && str_starts_with($token, 'A')
                    ? $token . '.' . str_repeat('A', 43) : null;
            }
        };
        $service = new AcmeChallenge($store);
        foreach (ValidationProfile::cases() as $profile) {
            $resolver = new ServiceResolver([self::HOST => [$service], 'http://other.example' => [$service]], $profile);
            foreach ([22, 255] as $size) {
                $token = 'A_' . str_repeat('-', $size - 2);
                $path = self::PREFIX . $token;
                $request = new EndpointContext(self::HOST . ':80', 'GET', $path);
                self::assertNull((new ServiceResolver())->resolve($request));
                $get = $resolver->resolve($request);
                self::assertSame(200, $get?->statusCode);
                self::assertSame($token . '.' . str_repeat('A', 43), $get->body);
                self::assertSame(['application/octet-stream'], $get->headers['Content-Type']);
                $head = $resolver->resolve(new EndpointContext(self::HOST, 'HEAD', $path));
                self::assertSame($get->headers, $head?->headers);
                self::assertSame('', $head->body);
                self::assertSame(404, $resolver->resolve(new EndpointContext('http://other.example', 'GET', $path))?->statusCode);
                self::assertNull($resolver->resolve(new EndpointContext('https://example.org', 'GET', $path)));
                self::assertSame(405, $resolver->resolve(new EndpointContext(self::HOST, 'POST', $path))?->statusCode);
                self::assertSame(413, $resolver->resolve(new EndpointContext(self::HOST, 'GET', $path, body: 'x'))?->statusCode);
            }
            foreach (['', '..', 'a/b', '%2F', str_repeat('a', 21), str_repeat('A', 256), str_repeat('A', 22) . '=', "bad\0"] as $bad) {
                self::assertNull($resolver->resolve(new EndpointContext(self::HOST, 'GET', self::PREFIX . $bad)));
            }
        }
    }

    public function testRedirectUsesOnlyConfiguredOriginAndToken(): void
    {
        $service = AcmeChallenge::redirect(self::HOST, 'https://validation.example');
        $resolver = new ServiceResolver([self::HOST => [$service]]);
        $path = self::PREFIX . str_repeat('a', 22);
        $result = $resolver->resolve(new EndpointContext(self::HOST, 'GET', $path, 'next=other'));
        self::assertSame(302, $result?->statusCode);
        self::assertSame(['https://validation.example' . $path], $result->headers['Location']);
        self::assertSame('', $result->body);
        self::assertSame(404, $resolver->resolve(new EndpointContext(self::HOST, 'GET', self::PREFIX . '%61' . str_repeat('a', 21)))?->statusCode);
        $this->expectException(InvalidArgumentException::class);
        AcmeChallenge::redirect(self::HOST, self::HOST . ':80');
    }

    public function testStoreFailuresAreOpaque(): void
    {
        $store = new class implements AcmeChallengeStore {
            public ?string $answer = null;

            public function lookup(Origin $origin, string $token): string
            {
                return $this->answer ?? throw new RuntimeException($origin->key() . $token);
            }
        };
        $resolver = new ServiceResolver([self::HOST => [new AcmeChallenge($store)]]);
        $token = str_repeat('b', 22);
        foreach ([null, '-----BEGIN PRIVATE KEY-----', str_repeat('a', 300), 'wrong.' . str_repeat('A', 43),
            $token . '.' . str_repeat('a', 42) . "\n", $token . '.' . str_repeat('B', 43)] as $answer) {
            $store->answer = $answer;
            $result = $resolver->resolve(new EndpointContext(self::HOST, 'GET', self::PREFIX . $token));
            self::assertSame(500, $result?->statusCode);
            self::assertSame('', $result->body);
            self::assertSame(['Cache-Control' => ['no-store']], $result->headers);
        }
    }
}
