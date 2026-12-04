<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Endpoint;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResolver;
use Alianet\WellKnown\Http\EndpointResult;
use Alianet\WellKnown\Http\Origin;
use Alianet\WellKnown\Http\Route;
use Alianet\WellKnown\Http\WebFingerRecord;
use Alianet\WellKnown\Tests\Fixtures\TestWebFingerProvider;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EndpointResolverTest extends TestCase
{
    private const ORIGIN = 'https://one.example';
    private const WEB_FINGER = '/.well-known/webfinger';

    public function testRedirectPoliciesAndMethods(): void
    {
        $resolver = new EndpointResolver([self::ORIGIN => [
            Endpoint::redirect(Route::ChangePassword, '/account/password?source=discovery'),
            Endpoint::redirect(Route::CalDav, 'https://dav.example/calendar'),
            Endpoint::redirect(Route::CardDav, '/contacts'),
        ]]);

        $password = $this->request($resolver, '/.well-known/change-password', 'HEAD', 'next=other');
        self::assertSame(302, $password->statusCode);
        self::assertSame(['/account/password?source=discovery'], $password->headers['Location']);
        self::assertSame(['no-store'], $password->headers['Cache-Control']);
        self::assertSame('', $password->body);
        self::assertArrayNotHasKey('Access-Control-Allow-Origin', $password->headers);

        foreach (['caldav' => 'https://dav.example/calendar', 'carddav' => '/contacts'] as $name => $target) {
            foreach (['OPTIONS', 'PROPFIND'] as $method) {
                $dav = $this->request($resolver, '/.well-known/' . $name, $method);
                self::assertSame(307, $dav->statusCode);
                self::assertSame([$target], $dav->headers['Location']);
                self::assertSame(['no-cache'], $dav->headers['Cache-Control']);
            }
        }

        $error = $this->request($resolver, '/.well-known/change-password', 'POST');
        self::assertSame(405, $error->statusCode);
        self::assertSame(['GET, HEAD'], $error->headers['Allow']);
        self::assertArrayNotHasKey('Location', $error->headers);
    }

    public function testIpv6OriginIdentity(): void
    {
        $expanded = 'HTTPS://[2001:0DB8:0:0:0:0:0:0001]:443';
        $compressed = 'https://[2001:db8::1]';
        $origin = Origin::fromString($expanded);
        self::assertSame($compressed, $origin->canonical());
        self::assertSame($compressed . ':443', $origin->key());
        self::assertNotSame(
            Origin::fromString('https://192.0.2.1')->key(),
            Origin::fromString('https://[::ffff:192.0.2.1]')->key(),
        );
        self::assertSame(
            Origin::fromString('https://[::ffff:c000:201]')->key(),
            Origin::fromString('https://[::ffff:192.0.2.1]')->key(),
        );

        $resolver = new EndpointResolver([$expanded => [Endpoint::redirect(Route::CalDav, '/calendar')]]);
        $path = '/.well-known/caldav';
        self::assertSame(307, $resolver->resolve(new EndpointContext($compressed, 'PROPFIND', $path))?->statusCode);
        foreach ([
            'http://[2001:db8::1]:443', 'https://[2001:db8::1]:8443', 'https://[2001:db8::2]',
            'https://[2001:db8::1%25eth0]', 'https://[2001:db8:::1]', 'https://user@[2001:db8::1]',
            'https://[2001:db8::1]:0443', 'https://[2001:db8::1]junk', 'https://[2001:db8::1]:65536',
        ] as $other) {
            self::assertNull($resolver->resolve(new EndpointContext($other, 'GET', $path)), $other);
        }

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Duplicate publication origin.');
        new EndpointResolver([$expanded => [], $compressed => []]);
    }

    #[DataProvider('malformedRedirectAuthorities')]
    public function testMalformedRedirectAuthorityIsRejected(string $target): void
    {
        $this->expectException(InvalidArgumentException::class);
        Endpoint::redirect(Route::CalDav, $target);
    }

    /** @return iterable<array{string}> */
    public static function malformedRedirectAuthorities(): iterable
    {
        yield ['https://dav.example:/calendar'];
        yield ['https://dav.example:443junk/calendar'];
        yield ['https://dav.example:0443/calendar'];
        yield ['https://dav.example:65536/calendar'];
    }

    public function testMatrixDiscoveryAndPreflight(): void
    {
        $resolver = new EndpointResolver([self::ORIGIN => [
            Endpoint::matrixClient('https://matrix.example/base/', 'https://identity.example'),
            Endpoint::matrixServer('[2001:db8::1]:8448'),
        ]]);

        $path = '/.well-known/matrix/client';
        $client = $this->request($resolver, $path);
        self::assertSame(200, $client->statusCode);
        self::assertSame(['application/json'], $client->headers['Content-Type']);
        self::assertSame(['*'], $client->headers['Access-Control-Allow-Origin']);
        self::assertSame(['public, max-age=300'], $client->headers['Cache-Control']);
        self::assertSame([
            'm.homeserver' => ['base_url' => 'https://matrix.example/base/'],
            'm.identity_server' => ['base_url' => 'https://identity.example'],
        ], json_decode($client->body, true, flags: \JSON_THROW_ON_ERROR));

        $head = $this->request($resolver, $path, 'HEAD');
        self::assertSame($client->headers, $head->headers);
        self::assertSame(200, $head->statusCode);
        self::assertSame('', $head->body);

        $preflight = $this->request($resolver, $path, 'OPTIONS');
        self::assertSame(204, $preflight->statusCode);
        self::assertSame(['GET, HEAD, OPTIONS'], $preflight->headers['Access-Control-Allow-Methods']);
        self::assertSame('', $preflight->body);

        $server = $this->request($resolver, '/.well-known/matrix/server');
        self::assertSame(200, $server->statusCode);
        self::assertSame(['m.server' => '[2001:db8::1]:8448'], json_decode($server->body, true));
        self::assertSame(['public, max-age=86400'], $server->headers['Cache-Control']);
        self::assertArrayNotHasKey('Access-Control-Allow-Origin', $server->headers);
    }

    public function testWebFingerRelFilteringAndTenantIsolation(): void
    {
        $resource = 'acct:a+b@one.example';
        $one = $this->provider($resource, 'https://one.example/profile');
        $two = $this->provider($resource, 'https://two.example/profile');
        $resolver = new EndpointResolver([
            self::ORIGIN => [Endpoint::webFinger($one)],
            'https://two.example' => [Endpoint::webFinger($two)],
        ]);
        $path = self::WEB_FINGER;
        $query = 'resource=acct%3Aa+b%40one.example&rel=alternate&rel=urn%3Aexample%3Aprofile&extension=ignored';

        $result = $this->request($resolver, $path, query: $query);
        self::assertSame(200, $result->statusCode);
        self::assertSame(['application/jrd+json'], $result->headers['Content-Type']);
        self::assertSame(['*'], $result->headers['Access-Control-Allow-Origin']);
        self::assertSame(['no-store'], $result->headers['Cache-Control']);
        self::assertSame([
            'subject' => $resource,
            'links' => [['rel' => 'urn:example:profile', 'href' => 'https://one.example/profile']],
        ], json_decode($result->body, true));
        self::assertSame([$resource], $one->lookups());
        self::assertSame([], $two->lookups());

        $second = $this->request($resolver, $path, query: $query, origin: 'https://two.example');
        self::assertStringContainsString('https://two.example/profile', $second->body);
        self::assertStringNotContainsString('https://one.example/profile', $second->body);

        $head = $this->request($resolver, $path, 'HEAD', $query);
        self::assertSame($result->headers, $head->headers);
        self::assertSame('', $head->body);
        $missing = $this->request($resolver, $path, query: 'resource=urn:example:missing');
        self::assertSame(404, $missing->statusCode);
        self::assertSame(['*'], $missing->headers['Access-Control-Allow-Origin']);
        $denied = $this->request($resolver, $path, 'POST', $query);
        self::assertSame(405, $denied->statusCode);
        self::assertSame(['GET, HEAD'], $denied->headers['Allow']);
        self::assertSame([$resource, $resource, 'urn:example:missing'], $one->lookups());
    }

    public function testWebFingerPreservesIdentifiersAndUsesRelationSpecificComparison(): void
    {
        $resource = 'https://One.Example:443/a%2Fb?value=x=y&other=a+b';
        $links = [
            ['rel' => 'Self', 'href' => $resource],
            ['rel' => 'https://One.Example:443/relation'],
            ['rel' => 'https://one.example/relation'],
        ];
        $provider = new TestWebFingerProvider(new WebFingerRecord($resource, $links));
        $resolver = new EndpointResolver([self::ORIGIN => [Endpoint::webFinger($provider)]]);
        $query = 'resource=' . rawurlencode($resource);
        $result = $this->request(
            $resolver,
            self::WEB_FINGER,
            query: $query . '&rel=self&rel=' . rawurlencode($links[1]['rel']),
            origin: 'HTTPS://ONE.EXAMPLE:443',
        );
        self::assertSame(200, $result->statusCode);
        self::assertSame([
            'subject' => $resource,
            'links' => [$links[0], $links[1]],
        ], json_decode($result->body, true));

        $unfiltered = $this->request($resolver, self::WEB_FINGER, query: $query);
        self::assertSame(['subject' => $resource, 'links' => $links], json_decode($unfiltered->body, true));
        $noMatch = $this->request($resolver, self::WEB_FINGER, query: $query . '&rel=https://one.example:443/relation');
        self::assertSame(['subject' => $resource, 'links' => []], json_decode($noMatch->body, true));
        $otherResource = str_replace('One.Example:443', 'one.example', $resource);
        $missing = $this->request($resolver, self::WEB_FINGER, query: 'resource=' . rawurlencode($otherResource));
        self::assertSame(404, $missing->statusCode);
        self::assertSame([$resource, $resource, $resource, $otherResource], $provider->lookups());
    }

    #[DataProvider('webFingerOrigins')]
    public function testWebFingerOriginPolicy(
        ValidationProfile $profile,
        string $origin,
        ?string $requestOrigin,
    ): void {
        $resource = 'acct:a@one.example';
        $provider = $this->provider($resource, 'https://one.example/profile');
        $endpoint = Endpoint::webFinger($provider, $profile);
        if ($requestOrigin === null) {
            $this->expectException(InvalidArgumentException::class);
            new EndpointResolver([$origin => [$endpoint]]);
            return;
        }

        $resolver = new EndpointResolver([$origin => [$endpoint]]);
        $query = 'resource=' . rawurlencode($resource);
        $result = $this->request($resolver, self::WEB_FINGER, query: $query, origin: $requestOrigin);
        self::assertSame(200, $result->statusCode);
        $parsed = Origin::fromString($requestOrigin);
        $otherScheme = $parsed->scheme === 'https' ? 'http' : 'https';
        foreach ([
            'https://other.example', "$requestOrigin/path", "$otherScheme://$parsed->host:$parsed->port",
            "$parsed->scheme://$parsed->host:9443",
        ] as $otherOrigin) {
            self::assertNull($resolver->resolve(new EndpointContext($otherOrigin, 'GET', self::WEB_FINGER, $query)));
        }
        self::assertNull($resolver->resolve(new EndpointContext($requestOrigin, 'GET', self::WEB_FINGER . '/', $query)));
        self::assertSame([$resource], $provider->lookups());
    }

    /** @return iterable<string, array{ValidationProfile, string, ?string}> */
    public static function webFingerOrigins(): iterable
    {
        $https = [
            'https://one.example' => 'HTTPS://ONE.EXAMPLE:443',
            'https://localhost:443' => 'https://localhost',
            'https://web:8443' => 'https://web:8443',
            'https://web.internal:8443' => 'https://web.internal:8443',
            'https://127.0.0.1' => 'https://127.0.0.1',
            'https://[::1]:8443' => 'https://[::1]:8443',
        ];
        $http = [
            'http://one.example:80' => 'http://one.example',
            'http://localhost' => 'http://localhost:80',
            'http://web:8080' => 'http://web:8080',
            'http://127.0.0.1:8080' => 'http://127.0.0.1:8080',
            'http://[::1]:8080' => 'http://[::1]:8080',
        ];
        $invalid = [
            'https://user@one.example', 'https://one.example/', 'https://one.example?x=1',
            'https://one.example#frag', 'http://[::zz]', 'http://999.0.0.1',
            'https://web:0', 'http://web:65536', 'ftp://web',
        ];

        foreach (ValidationProfile::cases() as $profile) {
            foreach ($https as $origin => $requestOrigin) {
                yield "$profile->value $origin" => [$profile, $origin, $requestOrigin];
            }
            foreach ($http as $origin => $requestOrigin) {
                yield "$profile->value $origin" => [
                    $profile, $origin, $profile === ValidationProfile::Strict ? null : $requestOrigin,
                ];
            }
            foreach ($invalid as $origin) {
                yield "$profile->value $origin" => [$profile, $origin, null];
            }
        }
    }

    public function testOnlyConfiguredExactPathsAreClaimed(): void
    {
        $resolver = new EndpointResolver([self::ORIGIN => [Endpoint::matrixServer('matrix.example:8448')]]);
        $paths = [
            '/.well-known/acme-challenge/token', '/.well-known/pki-validation/token',
            '/.well-known/matrix/client', '/.well-known/matrix/server/', '/.well-known/matrix/server/extra',
            '/.well-known/matrix/server?x=y', '/.well-known/matrix//server', '/.well-known/matrix/../matrix/server',
            '/.well-known/matrix%2fserver', '/.well-known/matrix/%73erver', '/.well-known/matrix/SERVER',
            '/.well-known/webfinger', 'https://one.example/.well-known/matrix/server',
        ];
        foreach ($paths as $path) {
            self::assertNull($resolver->resolve(new EndpointContext(self::ORIGIN, 'GET', $path)), $path);
        }

        foreach (['https://unknown.example', 'https://one.example:8443', 'http://one.example'] as $origin) {
            self::assertNull($resolver->resolve(new EndpointContext($origin, 'GET', '/.well-known/matrix/server')));
        }

        $defaultPort = new EndpointContext(self::ORIGIN . ':443', 'GET', '/.well-known/matrix/server');
        self::assertSame(200, $resolver->resolve($defaultPort)?->statusCode);

        self::assertNull((new EndpointResolver())->resolve(new EndpointContext(
            self::ORIGIN,
            'GET',
            '/.well-known/matrix/server',
        )));
    }

    #[DataProvider('malformedQueries')]
    public function testBadQueryDoesNotCallProvider(string $query): void
    {
        $provider = $this->provider('urn:example:public', 'https://one.example/profile');
        $resolver = new EndpointResolver([self::ORIGIN => [Endpoint::webFinger($provider)]]);
        $result = $this->request($resolver, self::WEB_FINGER, query: $query);
        self::assertSame(400, $result->statusCode);
        self::assertSame(['*'], $result->headers['Access-Control-Allow-Origin']);
        self::assertSame([], $provider->lookups());
    }

    /** @return iterable<array{string}> */
    public static function malformedQueries(): iterable
    {
        yield [''];
        yield ['rel=self'];
        yield ['resource=relative'];
        yield ['resource=https%3A%2F%2F'];
        yield ['resource=urn:example:public%0d'];
        yield ['resource=urn:example:public%ZZ'];
        yield ['resource=https://one.example/?redirect=x'];
        yield ['resource=urn:one&%72esource=urn:two'];
        yield ['resource[]=urn:one'];
        yield ['resource=urn:one&rel='];
        yield ['resource=urn:one' . str_repeat('&rel=self', 32)];
        yield ['resource=urn:' . str_repeat('x', 4096)];
    }

    private function request(
        EndpointResolver $resolver,
        string $path,
        string $method = 'GET',
        string $query = '',
        string $origin = self::ORIGIN,
    ): EndpointResult {
        $result = $resolver->resolve(new EndpointContext($origin, $method, $path, $query));
        self::assertNotNull($result);

        return $result;
    }

    private function provider(string $resource, string $href): TestWebFingerProvider
    {
        return new TestWebFingerProvider(new WebFingerRecord($resource, [
            ['rel' => 'urn:example:profile', 'href' => $href],
            ['rel' => 'self', 'href' => $resource],
        ]));
    }
}
