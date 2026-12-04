<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\Configuration;
use Alianet\WellKnown\Document\PublicationPolicy;
use Alianet\WellKnown\Document\Severity;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Endpoint;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResolver;
use Alianet\WellKnown\Http\Origin;
use Alianet\WellKnown\Http\Route;
use Alianet\WellKnown\StaticPublishing\PublicationPlan;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ChangePasswordTest extends TestCase
{
    private const PATH = '/.well-known/change-password';
    private const LOCATION = 'https://Accounts.example:443/Change/Password?source=%2fDiscovery';

    #[DataProvider('publicationOrigins')]
    public function testRedirectPublication(
        string $origin,
        string $canonical,
        int $port,
        ValidationProfile $profile,
        ?Severity $severity,
    ): void {
        $parsed = Origin::fromString($origin);
        self::assertSame($canonical, $parsed->canonical());
        self::assertSame($port, $parsed->port);
        self::assertSame($severity, PublicationPolicy::issue(Route::ChangePassword, $parsed, $profile)?->severity);

        $endpoint = Endpoint::redirect(Route::ChangePassword, self::LOCATION, $profile);
        if ($severity === Severity::Error) {
            $this->expectException(InvalidArgumentException::class);
            $this->expectExceptionMessage('The strict change-password publication policy requires HTTPS');
            new EndpointResolver([$origin => [$endpoint]]);

            return;
        }

        $resolver = new EndpointResolver([$origin => [$endpoint]]);
        foreach (['GET', 'HEAD'] as $method) {
            $result = $resolver->resolve(new EndpointContext($canonical, $method, self::PATH, 'next=/other'));
            self::assertNotNull($result);
            self::assertSame(302, $result->statusCode);
            self::assertSame(['Location' => [self::LOCATION], 'Cache-Control' => ['no-store']], $result->headers);
            self::assertSame('', $result->body);
        }

        $wrongScheme = $parsed->scheme === 'https' ? 'http' : 'https';
        $otherOrigins = [
            $wrongScheme . '://' . $parsed->host . ':' . $port,
            $parsed->scheme . '://' . $parsed->host . ':' . ($port + 1),
            $parsed->scheme . '://other.example:' . $port,
        ];
        foreach ($otherOrigins as $otherOrigin) {
            self::assertNull($resolver->resolve(new EndpointContext($otherOrigin, 'GET', self::PATH)));
        }

        if ($origin === $canonical) {
            return;
        }

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Duplicate publication origin.');
        new EndpointResolver([$origin => [$endpoint], $canonical => [$endpoint]]);
    }

    /** @return iterable<string, array{string, string, int, ValidationProfile, ?Severity}> */
    public static function publicationOrigins(): iterable
    {
        $hosts = ['service.example.com', 'service.test', 'localhost', 'web', '127.0.0.2', '[::1]', '[2001:db8::1]'];
        foreach (ValidationProfile::cases() as $profile) {
            foreach (['https' => 443, 'http' => 80] as $scheme => $defaultPort) {
                $severity = $scheme === 'https' ? null
                    : ($profile === ValidationProfile::Strict ? Severity::Error : Severity::Warning);
                foreach ($hosts as $host) {
                    $canonical = $scheme . '://' . $host;
                    yield "$profile->value $canonical" => [$canonical, $canonical, $defaultPort, $profile, $severity];
                    $explicit = strtoupper($canonical) . ':' . $defaultPort;
                    yield "$profile->value $explicit" => [$explicit, $canonical, $defaultPort, $profile, $severity];
                    $custom = $canonical . ':8443';
                    yield "$profile->value $custom" => [$custom, $custom, 8443, $profile, $severity];
                }
            }
        }
    }

    public function testExactDiscoveryPathAndAllowedMethods(): void
    {
        $origin = 'https://localhost';
        $resolver = new EndpointResolver([
            $origin => [Endpoint::redirect(Route::ChangePassword, '/Account/Password?lang=en')],
        ]);
        foreach ([self::PATH . '/', '/.well-known/Change-Password', '/.well-known/%63hange-password'] as $path) {
            self::assertNull($resolver->resolve(new EndpointContext($origin, 'GET', $path)));
        }

        $result = $resolver->resolve(new EndpointContext($origin, 'POST', self::PATH));
        self::assertSame(405, $result?->statusCode);
        self::assertSame(['GET, HEAD'], $result->headers['Allow']);
    }

    #[DataProvider('malformedOrigins')]
    public function testMalformedOriginFailsBeforePublicationPolicy(string $origin, ValidationProfile $profile): void
    {
        $endpoint = Endpoint::redirect(Route::ChangePassword, '/account/password', $profile);
        $resolver = new EndpointResolver(['https://web' => [$endpoint]]);
        self::assertNull($resolver->resolve(new EndpointContext($origin, 'GET', self::PATH)));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('valid host and port');
        new EndpointResolver([$origin => [$endpoint]]);
    }

    /** @return iterable<array{string, ValidationProfile}> */
    public static function malformedOrigins(): iterable
    {
        $origins = [
            'ftp://web', 'http://user@web', 'http://web/', 'https://web?query', 'https://web#fragment',
            'https://web:0', 'http://web:65536', 'https://[::gg]', 'http://127.1', "https://web\r\n",
        ];
        foreach (ValidationProfile::cases() as $profile) {
            foreach ($origins as $origin) {
                yield [$origin, $profile];
            }
        }
    }

    #[DataProvider('unsafeLocations')]
    public function testTargetRestrictionsApplyInEveryProfile(string $location, ValidationProfile $profile): void
    {
        $this->expectException(InvalidArgumentException::class);
        Endpoint::redirect(Route::ChangePassword, $location, $profile);
    }

    /** @return iterable<array{string, ValidationProfile}> */
    public static function unsafeLocations(): iterable
    {
        $locations = [
            self::PATH, 'https://web' . self::PATH, '//web/password', 'http://web/password',
            '/account/../password', '/%2fweb/password', "/account\r\nLocation: https://other.example",
        ];
        foreach (ValidationProfile::cases() as $profile) {
            foreach ($locations as $location) {
                yield [$location, $profile];
            }
        }
    }

    public function testDefaultConfigurationPublishesNeitherRouteNorFile(): void
    {
        $origin = 'https://web';
        $resolver = new EndpointResolver([$origin => []]);
        self::assertNull($resolver->resolve(new EndpointContext($origin, 'GET', self::PATH)));
        self::assertSame([], PublicationPlan::fromConfiguration(Configuration::fromArray([]), $origin)->files);

        $this->expectException(InvalidArgumentException::class);
        Configuration::fromArray(['endpoints' => ['change-password' => ['enabled' => true, 'mode' => 'static']]]);
    }
}
