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

final class MatrixServerTest extends TestCase
{
    /** @return iterable<string, array{ValidationProfile, string, string, ?Severity}> */
    public static function origins(): iterable
    {
        $origins = [
            ['HTTPS://EXAMPLE.COM:443', 'https://example.com', true],
            ['https://localhost', 'https://localhost', true],
            ['https://matrix', 'https://matrix', true],
            ['https://matrix.local', 'https://matrix.local', true],
            ['https://127.0.0.1:443', 'https://127.0.0.1', false],
            ['https://[::1]:443', 'https://[::1]', false],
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
        $standard = Standard::MatrixServer;
        $server = 'Matrix.Example:00443';
        $config = Configuration::fromArray([
            'endpoints' => [$standard->value => ['enabled' => true, 'server' => $server]],
        ]);
        $document = $config->documents[$standard->value];
        $legacy = Endpoint::matrixServer($server, $profile);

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
        $file = $static()->files['.well-known/matrix/server'];
        $request = new EndpointContext($canonical, 'GET', $standard->path());
        $resolver = new EndpointResolver([$origin => [$dynamic()]]);
        $result = $resolver->resolve($request);
        self::assertNotNull($result);
        self::assertSame(200, $result->statusCode);
        self::assertSame($file->body, $result->body);
        self::assertSame($result->body, $legacyResolver()->resolve($request)?->body);
        self::assertSame(['application/json'], $result->headers['Content-Type']);
        self::assertSame('application/json', $file->mediaType);
        self::assertSame('{"m.server":"' . $server . '"}', $result->body);
        self::assertSame(['public, max-age=86400'], $result->headers['Cache-Control']);
        self::assertArrayNotHasKey('Access-Control-Allow-Origin', $result->headers);
        $head = $resolver->resolve(new EndpointContext($canonical, 'HEAD', $standard->path()));
        self::assertNotNull($head);
        self::assertSame($result->headers, $head->headers);
        self::assertSame('', $head->body);
        self::assertSame(405, $resolver->resolve(
            new EndpointContext($canonical, 'OPTIONS', $standard->path()),
        )?->statusCode);
        self::assertNull($resolver->resolve(new EndpointContext($origin, 'GET', '/.well-known/Matrix/server')));
        self::assertNull($resolver->resolve(new EndpointContext($origin, 'GET', $standard->path() . '/')));
        $parsed = Origin::fromString($origin);
        $otherScheme = $parsed->scheme === 'https' ? 'http' : 'https';
        self::assertNull($resolver->resolve(new EndpointContext(
            "$otherScheme://$parsed->host:$parsed->port",
            'GET',
            $standard->path(),
        )));
        $otherPort = $parsed->port + 1;
        self::assertNull($resolver->resolve(new EndpointContext(
            "$parsed->scheme://$parsed->host:$otherPort",
            'GET',
            $standard->path(),
        )));
        self::assertNull($resolver->resolve(new EndpointContext('https://other.example', 'GET', $standard->path())));
        self::assertNull($resolver->resolve(new EndpointContext($origin, 'GET', '/.well-known/matrix/%73erver')));
    }

    public function testServerNamesAndDisabledConfiguration(): void
    {
        $standard = Standard::MatrixServer;
        foreach (ValidationProfile::cases() as $profile) {
            foreach (['Matrix.Example', 'matrix.example:8448', '192.0.2.1', '[2001:DB8::1]:65535', 'matrix:8008'] as $name) {
                $document = $standard->provide(['server' => $name]);
                self::assertTrue($standard->validate($document, profile: $profile)->isValid());
                self::assertSame('{"m.server":"' . $name . '"}', $standard->render($document, profile: $profile)->body);
            }

            foreach ([
                [],
                ['server' => 80],
                ['server' => ['m.server' => 'matrix.example']],
                ['server' => 'matrix.example', 'private_key' => 'private'],
                ...array_map(static fn(string $name): array => ['server' => $name], [
                    '', 'https://matrix.example', 'a@matrix', 'matrix/', 'matrix?', 'matrix#', "matrix\r\n",
                    'matrix:0', 'matrix:65536', 'matrix:123456', '127.1', '999.0.0.1', '::1', '[::g]', '[fe80::1%eth0]',
                ]),
            ] as $fields) {
                self::assertFalse($standard->validate($standard->provide($fields), profile: $profile)->isValid());
            }
        }

        $config = Configuration::fromArray(['endpoints' => ['matrix/server' => []]]);
        self::assertSame([], PublicationPlan::fromConfiguration($config, 'https://example.com')->files);
        self::assertNull((new EndpointResolver())->resolve(
            new EndpointContext('https://example.com', 'GET', $standard->path()),
        ));
    }
}
