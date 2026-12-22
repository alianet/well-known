<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\Ni;
use Alianet\WellKnown\Http\NiHandler;
use Alianet\WellKnown\Http\NiObject;
use Alianet\WellKnown\Http\Origin;
use Alianet\WellKnown\Http\ServiceResolver;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class NiTest extends TestCase
{
    private const string BASE = '/.well-known/ni/';
    private const string NAME = 'sha-256/f4OxZX_x_FO5LcGBSKHWXfwtSx-j1ncoSt3SABJtkGk';

    public function testRfcExample(): void
    {
        $handler = new class implements NiHandler {
            public function lookup(Origin $origin, string $algorithm, string $digest): NiObject
            {
                return new NiObject('Hello World!', 'text/plain');
            }
        };
        foreach (ValidationProfile::cases() as $profile) {
            $host = $profile === ValidationProfile::Strict ? 'https://data.example' : 'http://[::1]:8080';
            $resolver = new ServiceResolver([$host => [new Ni($handler)]], $profile);
            $path = self::BASE . self::NAME;
            $request = new EndpointContext($host, 'GET', $path, 'x=1&ct=TEXT%2fplain');
            self::assertNull((new ServiceResolver())->resolve($request));
            self::assertNull($resolver->resolve(new EndpointContext('https://other.example', 'GET', $path)));
            $get = $resolver->resolve($request);
            self::assertSame(200, $get?->statusCode);
            self::assertSame('Hello World!', $get->body);
            self::assertSame(['text/plain'], $get->headers['Content-Type']);
            $head = $resolver->resolve(new EndpointContext($host, 'HEAD', $path));
            self::assertSame($get->headers, $head?->headers);
            self::assertSame('', $head->body);
            $post = $resolver->resolve(new EndpointContext($host, 'POST', $path));
            self::assertSame(405, $post?->statusCode);
            self::assertSame(['GET, HEAD'], $post->headers['Allow']);
            self::assertSame(413, $resolver->resolve(new EndpointContext($host, 'GET', $path, body: 'x'))?->statusCode);
            self::assertSame(406, $resolver->resolve(new EndpointContext($host, 'GET', $path, 'ct=image/png'))?->statusCode);
            foreach (['ct=text/plain&%63t=text/plain', 'ct=%', 'a=%00', 'x=' . str_repeat('a', 2047)] as $query) {
                self::assertSame(400, $resolver->resolve(new EndpointContext($host, 'GET', $path, $query))?->statusCode);
            }
            foreach (['GET', 'HEAD'] as $method) {
                $mismatch = $resolver->resolve(new EndpointContext($host, $method, self::BASE . 'sha-256-32/AAAAAA'));
                self::assertSame(500, $mismatch?->statusCode);
                self::assertSame('', $mismatch->body);
            }
            self::assertSame(200, $resolver->resolve(new EndpointContext($host, 'GET', self::BASE . 'sha-256-32/f4OxZQ'))?->statusCode);
        }
    }

    public function testBinaryNames(): void
    {
        $object = new NiObject("\x00\xff");
        foreach ([
            'sha-256' => 'But9amnuGeX733SQGNPSq_oEvL0TZdsxLrhtxxaTibg',
            'sha-256-128' => 'But9amnuGeX733SQGNPSqw',
            'sha-256-120' => 'But9amnuGeX733SQGNPS',
            'sha-256-96' => 'But9amnuGeX733SQ',
            'sha-256-64' => 'But9amnuGeU',
            'sha-256-32' => 'But9ag',
            'sha-384' => 'rx8L2Hae0TZXJ9xfi6nV5m7mS7rcYc84KTq8jXHYUfW706ybOoq4meagHv1-gu4I',
            'sha-512' => '-5wEKUh2VQgv4Zf2TrjwRacGpKXeiBdHjuOrR-IIwn_YdQJFgCZhN5Tmmw0bP8aRZFZ1S9CAiEIhRFA2gttZhg',
            'sha3-224' => 'BrQglbLSIMy865RqY9tKh77zXVxTIU6SsEJ_4Q',
            'sha3-256' => 'F3CaLg1HNK2oKl9wQuRZxybtl5kkIWte7cdpQi1lWM8',
            'sha3-384' => 'dhASmtudm12H-nBMFLKnkWibOCeIr0iWUgtMHS-UI7jG6JkTvgFN6VmcXXRzEqX3',
            'sha3-512' => 'xX2jS1z0_KQN0P3EC62uThwwDIkPlFvPOG4BbAKfJot8SgiMjQwsbj1Qh0yzVXS1J6ETFluW38nk5DJ2SNk-Ig',
        ] as $algorithm => $digest) {
            self::assertSame($digest, Ni::digest($object, $algorithm));
            self::assertMatchesRegularExpression('~\A' . Ni::pairPattern() . '\z~', $algorithm . '/' . $digest);
        }
        $this->expectException(InvalidArgumentException::class);
        Ni::digest($object, 'sha256');
    }

    public function testApplicationRedirect(): void
    {
        $handler = new class implements NiHandler {
            public function lookup(Origin $origin, string $algorithm, string $digest): string
            {
                return $origin->host === 'first.example' ? '/public/item' : '//unsafe.example';
            }
        };
        $service = new Ni($handler);
        $resolver = new ServiceResolver(['https://first.example' => [$service], 'https://second.example' => [$service]]);
        $path = self::BASE . self::NAME;
        $redirect = $resolver->resolve(new EndpointContext('https://first.example', 'GET', $path));
        self::assertSame(307, $redirect?->statusCode);
        self::assertSame(['/public/item'], $redirect->headers['Location']);
        $failure = $resolver->resolve(new EndpointContext('https://second.example', 'GET', $path));
        self::assertSame(500, $failure?->statusCode);
        self::assertArrayNotHasKey('Location', $failure->headers);
    }

    public function testCanonicalPairsBeforeRedirect(): void
    {
        $host = 'http://localhost:9000';
        $resolver = new ServiceResolver([$host => [new Ni('/store/')]]);
        foreach (['sha256/f4OxZQ', 'md5/abcdef', 'sha-256/f4OxZQ', 'sha-256-32/f4OxZR', 'sha-256-32/f4OxZQ=', 'sha-256-32/+4OxZQ', 'sha-256-32/%664OxZQ', self::NAME . '/x'] as $pair) {
            $result = $resolver->resolve(new EndpointContext($host, 'GET', self::BASE . $pair));
            self::assertSame(404, $result->statusCode ?? 404);
        }
        $result = $resolver->resolve(new EndpointContext($host, 'GET', self::BASE . self::NAME, 'x=1'));
        self::assertSame(307, $result?->statusCode);
        self::assertSame(['/store/' . self::NAME], $result->headers['Location']);
        $this->expectException(InvalidArgumentException::class);
        new Ni('//evil.example');
    }

    public function testObjectLimits(): void
    {
        $bytes = str_repeat('a', NiObject::MAX_BYTES);
        self::assertSame($bytes, (new NiObject($bytes))->body);
        foreach ([$bytes . 'x', '-----BEGIN PRIVATE KEY-----', "a\0", 'html'] as $invalid) {
            try {
                new NiObject($invalid, $invalid === 'html' ? 'text/html' : 'text/plain');
                self::fail('Accepted unsafe object.');
            } catch (InvalidArgumentException $exception) {
                self::assertStringNotContainsString('PRIVATE KEY', $exception->getMessage());
            }
        }
    }
}
