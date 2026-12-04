<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\Configuration;
use Alianet\WellKnown\Document\Severity;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Endpoint;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResolver;
use Alianet\WellKnown\Http\Origin;
use Alianet\WellKnown\StaticPublishing\PublicationPlan;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MatrixClientTest extends TestCase
{
    /** @return iterable<string, array{ValidationProfile, string, string, ?Severity}> */
    public static function origins(): iterable
    {
        $origins = [
            ['HTTPS://EXAMPLE.COM:443', 'https://example.com', true],
            ['https://localhost', 'https://localhost', true],
            ['https://matrix', 'https://matrix', true],
            ['https://matrix.local', 'https://matrix.local', true],
            ['https://127.0.0.1:443', 'https://127.0.0.1', true],
            ['https://[::1]:443', 'https://[::1]', true],
            ['https://example.com:8448', 'https://example.com:8448', false],
            ['https://[::1]:8443', 'https://[::1]:8443', false],
            ['http://example.com:80', 'http://example.com', false],
            ['http://localhost:8080', 'http://localhost:8080', false],
            ['http://matrix:8008', 'http://matrix:8008', false],
            ['http://127.0.0.1:8080', 'http://127.0.0.1:8080', false],
            ['http://[::1]:8080', 'http://[::1]:8080', false],
        ];
        foreach (ValidationProfile::cases() as $profile) {
            foreach ($origins as [$origin, $canonical, $strict]) {
                yield "$profile->value $origin" => [
                    $profile, $origin, $canonical,
                    $strict ? null : ($profile === ValidationProfile::Strict ? Severity::Error : Severity::Warning),
                ];
            }
            foreach ([
                'https://u@matrix.example', 'https://matrix.example/', 'https://matrix.example?',
                'https://matrix.example#', 'https://matrix.example:0', 'https://matrix.example:65536',
                'https://127.1', 'https://[::invalid]', 'ftp://matrix.example',
            ] as $invalid) {
                yield "$profile->value $invalid" => [$profile, $invalid, '', Severity::Error];
            }
        }
    }

    #[DataProvider('origins')]
    public function testPublicationModes(
        ValidationProfile $profile,
        string $origin,
        string $canonical,
        ?Severity $issue,
    ): void {
        $standard = Standard::MatrixClient;
        $homeserver = 'https://Matrix.Example:443/CLIENT/%7e/';
        $identity = 'https://[2001:db8::1]:8448/identity';
        $settings = ['homeserver' => $homeserver, 'identity_server' => $identity];
        $config = Configuration::fromArray(['endpoints' => [$standard->value => ['enabled' => true] + $settings]]);
        $document = $config->documents[$standard->value];
        $legacy = Endpoint::matrixClient($homeserver, $identity, $profile);

        if ($canonical !== '') {
            self::assertSame($canonical, Origin::fromString($origin)->canonical());
            self::assertSame($issue, $standard->publicationOriginIssue($origin, $profile)?->severity);
        }

        $publish = [
            static fn() => PublicationPlan::fromConfiguration($config, $origin, profile: $profile),
            static fn() => Endpoint::discovery($document, $origin, $profile),
            static fn() => new EndpointResolver([$origin => [$legacy]]),
        ];
        if ($issue === Severity::Error) {
            foreach ($publish as $operation) {
                try {
                    $operation();
                    self::fail('Expected publication to fail.');
                } catch (InvalidArgumentException $exception) {
                    self::assertNotSame('', $exception->getMessage());
                }
            }

            return;
        }

        [$static, $dynamic, $legacyResolver] = $publish;
        $file = $static()->files['.well-known/matrix/client'];
        $request = new EndpointContext($canonical, 'GET', $standard->path());
        $resolver = new EndpointResolver([$origin => [$dynamic()]]);
        $result = $resolver->resolve($request);
        self::assertNotNull($result);
        self::assertSame(200, $result->statusCode);
        self::assertSame($file->body, $result->body);
        self::assertSame($result->body, $legacyResolver()->resolve($request)?->body);
        self::assertSame(['application/json'], $result->headers['Content-Type']);
        self::assertSame([
            'm.homeserver' => ['base_url' => $homeserver],
            'm.identity_server' => ['base_url' => $identity],
        ], json_decode($result->body, true, flags: \JSON_THROW_ON_ERROR));
        self::assertNull($resolver->resolve(new EndpointContext($origin, 'GET', '/.well-known/Matrix/client')));
        self::assertNull($resolver->resolve(new EndpointContext($origin, 'GET', $standard->path() . '/')));
        $parsed = Origin::fromString($origin);
        $otherPort = $parsed->port + 1;
        self::assertNull($resolver->resolve(new EndpointContext(
            "$parsed->scheme://$parsed->host:$otherPort",
            'GET',
            $standard->path(),
        )));
        self::assertNull($resolver->resolve(new EndpointContext('https://other.example', 'GET', $standard->path())));
        self::assertNull($resolver->resolve(new EndpointContext($origin, 'GET', '/.well-known/matrix/%63lient')));
    }

    public function testBaseUrlsAndDisabledConfiguration(): void
    {
        $standard = Standard::MatrixClient;
        $local = $standard->provide(['homeserver' => 'http://matrix:8008/']);
        foreach (ValidationProfile::cases() as $profile) {
            $result = $standard->validate($local, profile: $profile);
            $preview = $profile !== ValidationProfile::Strict;
            self::assertSame($preview, $result->isValid());
            self::assertSame($preview ? Severity::Warning : Severity::Error, $result->issues[0]->severity);
            foreach ([
                [],
                ['homeserver' => ['base_url' => 'https://matrix.example']],
                ['homeserver' => 'https://matrix.example', 'identity_server' => null],
                ['homeserver' => 'https://matrix.example', 'private_key' => 'private'],
                ...array_map(static fn(string $url): array => ['homeserver' => $url], [
                    'https://a@matrix', 'https://matrix?', 'https://matrix#', 'https://matrix/%0a',
                    'https://matrix/%xx', 'https://matrix/a[b]', 'https://matrix:65536',
                    'https://127.1/', '/matrix', 'ftp://matrix/', "https://matrix/\r\n",
                ]),
            ] as $fields) {
                self::assertFalse($standard->validate($standard->provide($fields), profile: $profile)->isValid());
            }
        }

        $config = Configuration::fromArray(['endpoints' => ['matrix/client' => []]]);
        self::assertSame([], PublicationPlan::fromConfiguration($config, 'https://example.com')->files);
        self::assertNull((new EndpointResolver())->resolve(
            new EndpointContext('https://example.com', 'GET', $standard->path()),
        ));
    }
}
