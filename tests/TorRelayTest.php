<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Capability\ResourceCatalog;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Endpoint;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResolver;
use PHPUnit\Framework\TestCase;

final class TorRelayTest extends TestCase
{
    private const string RSA = 'a234567890123456789012345678901234567abc';
    private const string KEY = 'yp0fwtp4aa/VMyZJGz8vN7Km3zYet1YBZwqZEk1CwHI';

    public function testExactPathsAndIsolation(): void
    {
        self::assertNull(ResourceCatalog::get('tor-relay'));
        foreach (ValidationProfile::cases() as $profile) {
            $origin = $profile === ValidationProfile::Strict ? 'https://example.com' : 'http://web:8080';
            $keys = [self::KEY, ucfirst(self::KEY)];
            $documents = [
                Standard::TorRelayRsa->provide(['fingerprints' => [self::RSA]]),
                Standard::TorRelayEd25519->provide(['publicKeys' => $keys]),
            ];
            $resolver = new EndpointResolver([$origin => [
                Endpoint::discovery($documents[0], $origin, $profile),
                Endpoint::discovery($documents[1], $origin, $profile),
            ]]);
            foreach (['/.well-known/tor-relay', '/.well-known/tor-relay/', '/.well-known/tor-relay/extra'] as $path) {
                self::assertNull($resolver->resolve(new EndpointContext($origin, 'GET', $path)));
            }

            foreach ([Standard::TorRelayRsa, Standard::TorRelayEd25519] as $standard) {
                self::assertSame('tor-relay', ResourceCatalog::get($standard->value)?->registrationSuffix);
                $path = $standard->path();
                $request = new EndpointContext($origin, 'GET', $path);
                self::assertNull((new EndpointResolver())->resolve($request));
                $get = $resolver->resolve($request);
                self::assertSame(200, $get?->statusCode);
                $expected = $standard === Standard::TorRelayRsa ? strtoupper(self::RSA) : implode("\n", $keys);
                self::assertSame($expected . "\n", $get->body);
                self::assertSame(['text/plain; charset=utf-8'], $get->headers['Content-Type']);
                self::assertSame(['no-store'], $get->headers['Cache-Control']);
                $head = $resolver->resolve(new EndpointContext($origin, 'HEAD', $path));
                self::assertSame(200, $head?->statusCode);
                self::assertSame('', $head->body);
                self::assertSame(405, $resolver->resolve(new EndpointContext($origin, 'POST', $path))?->statusCode);
                self::assertNull($resolver->resolve(new EndpointContext('https://other.example', 'GET', $path)));
                self::assertNull($resolver->resolve(new EndpointContext('https://example.com:8443', 'GET', $path)));
            }
        }
    }

    public function testInvalidIdentifiers(): void
    {
        foreach ([
            [Standard::TorRelayRsa, 'fingerprints', self::RSA, [strtoupper(self::RSA), str_repeat('g', 40)]],
            [Standard::TorRelayEd25519, 'publicKeys', self::KEY, [
                str_repeat('_', 43), str_repeat('B', 43), self::KEY . '=', base64_encode(str_repeat('x', 64)),
            ]],
        ] as [$standard, $field, $valid, $invalid]) {
            foreach ([[], [$field => []], [$field => $valid], [$field => [$valid], 'extra' => true],
                ...array_map(static fn(mixed $value): array => [$field => [$valid, $value]], [
                    ...$invalid, $valid, 42, '', substr($valid, 1), $valid . '0', $valid . "\n", "\0" . substr($valid, 1),
                    '-----BEGIN PRIVATE KEY-----',
                ]),
            ] as $fields) {
                foreach (ValidationProfile::cases() as $profile) {
                    $result = $standard->validate($standard->provide($fields), profile: $profile);
                    self::assertFalse($result->isValid());
                    self::assertStringNotContainsString('PRIVATE', $result->issues[0]->message);
                }
            }
        }
    }

    public function testSizeIncludesLineFeeds(): void
    {
        foreach ([[Standard::TorRelayRsa, 'fingerprints', 41], [Standard::TorRelayEd25519, 'publicKeys', 44]] as [$standard, $field, $width]) {
            $limit = intdiv(1_000_000, $width);
            $values = [];
            for ($i = 0; $i <= $limit; ++$i) {
                $values[] = $width === 41 ? \sprintf('%040x', $i) : rtrim(base64_encode(\sprintf('%032d', $i)), '=');
            }

            $result = $standard->validate($standard->provide([$field => $values]));
            self::assertFalse($result->isValid());
            array_pop($values);
            self::assertSame($limit * $width, \strlen($standard->render($standard->provide([$field => $values]))->body));
        }
    }
}
