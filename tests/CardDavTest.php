<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\Configuration;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Endpoint;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResolver;
use Alianet\WellKnown\Http\Origin;
use Alianet\WellKnown\Http\Route;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CardDavTest extends TestCase
{
    private const PATH = '/.well-known/carddav';

    /** @return iterable<array{ValidationProfile, string, string, int}> */
    public static function origins(): iterable
    {
        $hosts = ['contacts.example.com', 'contacts.test', 'localhost', 'contacts', '127.0.0.1', '[::1]'];
        $endpoints = [
            ['https', 443],
            ['https', 8443],
            ['http', 80],
            ['http', 8080],
        ];
        foreach (ValidationProfile::cases() as $profile) {
            foreach ($hosts as $host) {
                foreach ($endpoints as [$scheme, $port]) {
                    yield [$profile, $scheme, $host, $port];
                }
            }
        }
    }

    #[DataProvider('origins')]
    public function testRedirectPublicationOrigins(
        ValidationProfile $profile,
        string $scheme,
        string $host,
        int $port,
    ): void {
        $origin = $scheme . '://' . $host . ':' . $port;
        $endpoint = Endpoint::redirect(Route::CardDav, '/contacts', $profile);
        if ($profile === ValidationProfile::Strict && $scheme === 'http') {
            $this->expectException(InvalidArgumentException::class);
            $this->expectExceptionMessage('The strict CardDAV publication policy requires HTTPS');
            new EndpointResolver([$origin => [$endpoint]]);
            return;
        }

        $resolver = new EndpointResolver([$origin => [$endpoint]]);
        $canonical = $scheme . '://' . $host;
        if ($port !== ($scheme === 'https' ? 443 : 80)) {
            $canonical .= ':' . $port;
        }

        self::assertSame($canonical, Origin::fromString($origin)->canonical());
        $request = new EndpointContext(strtoupper($canonical), 'PROPFIND', self::PATH);
        self::assertSame(['/contacts'], $resolver->resolve($request)?->headers['Location']);
    }

    /** @return iterable<array{ValidationProfile}> */
    public static function profiles(): iterable
    {
        foreach (ValidationProfile::cases() as $profile) {
            yield [$profile];
        }
    }

    #[DataProvider('profiles')]
    public function testExactDiscoveryRequestAndLocation(ValidationProfile $profile): void
    {
        $origin = 'https://contacts.test';
        $location = 'https://DAV.example.com:443/AddressBook/?Tenant=Contacts';
        $endpoint = Endpoint::redirect(Route::CardDav, $location, $profile);
        $resolver = new EndpointResolver([$origin => [$endpoint]]);

        foreach (['GET', 'HEAD', 'OPTIONS', 'PROPFIND'] as $method) {
            $result = $resolver->resolve(new EndpointContext($origin, $method, self::PATH, 'Tenant=ignored'));
            self::assertNotNull($result);
            self::assertSame(307, $result->statusCode);
            self::assertSame(['Location' => [$location], 'Cache-Control' => ['no-cache']], $result->headers);
            self::assertSame('', $result->body);
        }

        foreach (['POST', 'propfind'] as $method) {
            $result = $resolver->resolve(new EndpointContext($origin, $method, self::PATH));
            self::assertSame(405, $result?->statusCode);
            self::assertSame(['GET, HEAD, OPTIONS, PROPFIND'], $result->headers['Allow']);
        }

        foreach ([self::PATH . '/', '/.well-known/CardDAV', '/.well-known/%63arddav', '/AddressBook/'] as $path) {
            self::assertNull($resolver->resolve(new EndpointContext($origin, 'GET', $path)));
        }

        foreach (['https://other.test', $origin . ':8443', 'http://contacts.test:443'] as $otherOrigin) {
            self::assertNull($resolver->resolve(new EndpointContext($otherOrigin, 'GET', self::PATH)));
        }

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Duplicate publication origin.');
        new EndpointResolver([$origin => [$endpoint], 'HTTPS://Contacts.test:443' => [$endpoint]]);
    }

    /** @return iterable<array{ValidationProfile, string}> */
    public static function malformedOrigins(): iterable
    {
        $malformedOrigins = [
            'ftp://contacts.test', 'https://user@contacts.test', 'https://contacts.test/',
            'https://contacts.test?next', 'https://contacts.test#fragment', 'https://contacts.test:0',
            'https://contacts.test:65536', 'https://[::gg]:443', 'http://127.1',
        ];
        foreach (ValidationProfile::cases() as $profile) {
            foreach ($malformedOrigins as $origin) {
                yield [$profile, $origin];
            }
        }
    }

    #[DataProvider('malformedOrigins')]
    public function testMalformedOriginIsRejected(ValidationProfile $profile, string $origin): void
    {
        $endpoint = Endpoint::redirect(Route::CardDav, '/contacts', $profile);
        $resolver = new EndpointResolver(['https://contacts.test' => [$endpoint]]);
        self::assertNull($resolver->resolve(new EndpointContext($origin, 'PROPFIND', self::PATH)));

        $this->expectException(InvalidArgumentException::class);
        new EndpointResolver([$origin => [$endpoint]]);
    }

    /** @return iterable<array{ValidationProfile, string}> */
    public static function unsafeLocations(): iterable
    {
        $unsafeLocations = [
            '//other.test/contacts', 'http://other.test/contacts', 'https://user@other.test/contacts',
            'https://other.test/contacts#fragment', self::PATH, 'https://other.test' . self::PATH,
            '/a/../contacts', '/%2fother.test/contacts', "/contacts\r\nX-Injected: yes",
        ];
        foreach (ValidationProfile::cases() as $profile) {
            foreach ($unsafeLocations as $location) {
                yield [$profile, $location];
            }
        }
    }

    #[DataProvider('unsafeLocations')]
    public function testUnsafeLocationIsRejected(ValidationProfile $profile, string $location): void
    {
        $this->expectException(InvalidArgumentException::class);
        Endpoint::redirect(Route::CardDav, $location, $profile);
    }

    public function testUnconfiguredDiscoveryLeavesTheRouteUnclaimed(): void
    {
        $request = new EndpointContext('https://contacts.test', 'PROPFIND', self::PATH);
        self::assertNull((new EndpointResolver())->resolve($request));
    }

    public function testCardDavHasNoStaticDocument(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Configuration::fromArray(['endpoints' => ['carddav' => ['enabled' => true, 'mode' => 'static']]]);
    }
}
