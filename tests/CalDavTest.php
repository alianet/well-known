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

final class CalDavTest extends TestCase
{
    private const PATH = '/.well-known/caldav';

    #[DataProvider('publicationOrigins')]
    public function testDiscoveryResponse(string $origin, ValidationProfile $profile): void
    {
        $resolver = new EndpointResolver([
            $origin => [Endpoint::redirect(Route::CalDav, '/servlet/caldav', $profile)],
        ]);
        foreach (['GET', 'HEAD', 'OPTIONS', 'PROPFIND'] as $method) {
            $result = $resolver->resolve(new EndpointContext($origin, $method, self::PATH, 'next=ignored'));
            self::assertNotNull($result);
            self::assertSame(307, $result->statusCode);
            self::assertSame([
                'Location' => ['/servlet/caldav'],
                'Cache-Control' => ['no-cache'],
            ], $result->headers);
            self::assertSame('', $result->body);
        }

        $unsupported = $resolver->resolve(new EndpointContext($origin, 'POST', self::PATH));
        self::assertSame(405, $unsupported?->statusCode);
        self::assertSame(['GET, HEAD, OPTIONS, PROPFIND'], $unsupported->headers['Allow']);
        self::assertNull($resolver->resolve(new EndpointContext($origin, 'GET', self::PATH . '/')));
        self::assertNull($resolver->resolve(new EndpointContext($origin, 'GET', '/.well-known/CalDAV')));
        self::assertNull($resolver->resolve(new EndpointContext($origin, 'GET', '/.well-known/%63aldav')));
        self::assertNull($resolver->resolve(new EndpointContext($origin, 'GET', '/servlet/caldav')));
        self::assertNull($resolver->resolve(new EndpointContext('https://other.example', 'GET', self::PATH)));
    }

    /** @return iterable<array{string, ValidationProfile}> */
    public static function publicationOrigins(): iterable
    {
        $hosts = ['calendar.example.com', 'calendar.test', 'localhost', 'calendar', '127.0.0.1', '[::1]'];
        foreach (ValidationProfile::cases() as $profile) {
            foreach ($hosts as $host) {
                yield ['https://' . $host, $profile];
                yield ['https://' . $host . ':8443', $profile];
                if ($profile === ValidationProfile::Strict) {
                    continue;
                }

                yield ['http://' . $host, $profile];
                yield ['http://' . $host . ':8080', $profile];
            }
        }
    }

    #[DataProvider('defaultPortOrigins')]
    public function testDefaultPortEquivalenceAndExactLocation(
        string $origin,
        string $equivalent,
        string $wrongScheme,
        ValidationProfile $profile,
    ): void {
        $location = 'https://Calendar.example.com:443/Service/?tenant=Calendar';
        $endpoint = Endpoint::redirect(Route::CalDav, $location, $profile);
        $resolver = new EndpointResolver([$origin => [$endpoint]]);
        $result = $resolver->resolve(new EndpointContext($equivalent, 'PROPFIND', self::PATH, 'tenant=ignored'));

        self::assertSame($origin, Origin::fromString($equivalent)->canonical());
        self::assertSame([$location], $result?->headers['Location']);
        self::assertNull($resolver->resolve(new EndpointContext($origin . ':8443', 'GET', self::PATH)));
        self::assertNull($resolver->resolve(new EndpointContext($wrongScheme, 'GET', self::PATH)));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Duplicate publication origin.');
        new EndpointResolver([$origin => [$endpoint], $equivalent => [$endpoint]]);
    }

    /** @return iterable<array{string, string, string, ValidationProfile}> */
    public static function defaultPortOrigins(): iterable
    {
        foreach (ValidationProfile::cases() as $profile) {
            yield ['https://calendar.test', 'HTTPS://Calendar.test:443', 'http://calendar.test:443', $profile];
            if ($profile === ValidationProfile::Strict) {
                continue;
            }

            yield ['http://calendar.test', 'HTTP://Calendar.test:80', 'https://calendar.test:80', $profile];
        }
    }

    #[DataProvider('malformedOrigins')]
    public function testMalformedOriginCannotBeConfiguredOrRouted(string $origin, ValidationProfile $profile): void
    {
        $endpoint = Endpoint::redirect(Route::CalDav, '/calendars', $profile);
        $resolver = new EndpointResolver(['https://calendar.test' => [$endpoint]]);
        self::assertNull($resolver->resolve(new EndpointContext($origin, 'GET', self::PATH)));

        $this->expectException(InvalidArgumentException::class);
        new EndpointResolver([$origin => [$endpoint]]);
    }

    /** @return iterable<array{string, ValidationProfile}> */
    public static function malformedOrigins(): iterable
    {
        foreach (ValidationProfile::cases() as $profile) {
            yield ['ftp://calendar.test', $profile];
            yield ['https://user@calendar.test', $profile];
            yield ['https://calendar.test/', $profile];
            yield ['https://calendar.test?query', $profile];
            yield ['https://calendar.test#fragment', $profile];
            yield ['https://calendar.test:0', $profile];
            yield ['https://calendar.test:65536', $profile];
            yield ['https://[::gg]:443', $profile];
            yield ['https://127.1', $profile];
        }
    }

    public function testDefaultStrictProfileRejectsHttp(): void
    {
        $endpoint = Endpoint::redirect(Route::CalDav, '/calendars');
        $this->expectException(InvalidArgumentException::class);
        new EndpointResolver(['http://localhost:8080' => [$endpoint]]);
    }

    public function testDiscoveryIsDisabledByDefaultAndIsNotAStaticDocument(): void
    {
        $resolver = new EndpointResolver(['https://calendar.example' => []]);
        self::assertNull($resolver->resolve(new EndpointContext('https://calendar.example', 'GET', self::PATH)));

        $this->expectException(InvalidArgumentException::class);
        Configuration::fromArray(['endpoints' => ['caldav' => ['enabled' => true, 'mode' => 'static']]]);
    }

    #[DataProvider('unsafeLocations')]
    public function testRedirectSafetyAppliesInEveryProfile(string $location, ValidationProfile $profile): void
    {
        $this->expectException(InvalidArgumentException::class);
        Endpoint::redirect(Route::CalDav, $location, $profile);
    }

    /** @return iterable<array{string, ValidationProfile}> */
    public static function unsafeLocations(): iterable
    {
        foreach (ValidationProfile::cases() as $profile) {
            yield ['//other.example/calendar', $profile];
            yield ['http://other.example/calendar', $profile];
            yield ['https://user@calendar.example/service', $profile];
            yield ['/.well-known/caldav', $profile];
            yield ['https://calendar.example/.well-known/caldav', $profile];
            yield ['/a/../calendar', $profile];
            yield ['/%2fother.example/calendar', $profile];
            yield ["/calendar\r\nX-Injected: yes", $profile];
        }
    }
}
