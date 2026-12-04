<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\Configuration;
use Alianet\WellKnown\Document\InvalidDocument;
use Alianet\WellKnown\Document\Severity;
use Alianet\WellKnown\Document\Standard;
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

final class WebAuthnTest extends TestCase
{
    private const string PATH = '/.well-known/webauthn';
    private const array ORIGINS = [
        'https://related.example.net:8443',
        'https://related.example.net',
        'https://xn--bcher-kva.example.org',
    ];

    /** @return iterable<string, array{ValidationProfile, string, string, int, ?Severity}> */
    public static function origins(): iterable
    {
        $hosts = ['publisher.example.com', 'service.test', 'service.local', 'localhost', 'web', '127.0.0.1', '[::1]'];
        foreach (ValidationProfile::cases() as $profile) {
            foreach (['https' => 443, 'http' => 80] as $scheme => $defaultPort) {
                foreach ($hosts as $host) {
                    $base = "$scheme://$host";
                    foreach ([$base, strtoupper($base) . ":$defaultPort", "$base:8443"] as $origin) {
                        $port = str_ends_with($origin, ':8443') ? 8443 : $defaultPort;
                        $canonical = $port === 8443 ? $origin : $base;
                        $production = $scheme === 'https' && $port === 443 && $host === 'publisher.example.com';
                        $severity = $production ? null
                            : ($profile === ValidationProfile::Strict ? Severity::Error : Severity::Warning);
                        yield "$profile->value $origin" => [$profile, $origin, $canonical, $port, $severity];
                    }
                }
            }
        }
    }

    #[DataProvider('origins')]
    public function testPublication(
        ValidationProfile $profile,
        string $origin,
        string $canonical,
        int $port,
        ?Severity $severity,
    ): void {
        $standard = Standard::WebAuthn;
        $fields = ['origins' => self::ORIGINS];
        $parsed = Origin::fromString($origin);
        self::assertSame($canonical, $parsed->canonical());
        self::assertSame($port, $parsed->port);
        $config = Configuration::fromArray(['endpoints' => [$standard->value => ['enabled' => true] + $fields]]);
        $document = $config->documents[$standard->value];
        self::assertSame($severity, $standard->publicationOriginIssue($origin, $profile)?->severity);
        if ($severity === Severity::Error) {
            $publishers = [
                static fn() => PublicationPlan::fromConfiguration($config, $origin, profile: $profile),
                static fn() => Endpoint::discovery($document, $origin, $profile),
            ];
            foreach ($publishers as $publish) {
                try {
                    $publish();
                    self::fail('Strict publication must reject origins outside the production policy.');
                } catch (InvalidDocument $error) {
                    self::assertSame('invalid_origin', $error->issue->code);
                }
            }

            return;
        }

        $plan = PublicationPlan::fromConfiguration($config, $origin, profile: $profile);
        $file = $plan->files[substr(self::PATH, 1)];
        $resolver = new EndpointResolver([$origin => [Endpoint::discovery($document, $origin, $profile)]]);
        $get = $resolver->resolve(new EndpointContext($canonical, 'GET', self::PATH));
        self::assertNotNull($get);
        self::assertSame(200, $get->statusCode);
        self::assertSame(['Content-Type' => ['application/json'], 'Cache-Control' => ['no-store']], $get->headers);
        self::assertSame('application/json', $file->mediaType);
        self::assertSame(
            json_encode(['origins' => self::ORIGINS], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES) . "\n",
            $file->body,
        );
        self::assertSame($file->body, $get->body);
        $head = $resolver->resolve(new EndpointContext($canonical, 'HEAD', self::PATH));
        self::assertNotNull($head);
        self::assertSame(200, $head->statusCode);
        self::assertSame($get->headers, $head->headers);
        self::assertSame('', $head->body);
        self::assertSame(405, $resolver->resolve(new EndpointContext($canonical, 'POST', self::PATH))?->statusCode);
        foreach ([self::PATH . '/extra', strtoupper(self::PATH), '/.well-known/%77ebauthn'] as $path) {
            self::assertNull($resolver->resolve(new EndpointContext($canonical, 'GET', $path)));
        }
        self::assertNull($resolver->resolve(new EndpointContext('https://other.example.com', 'GET', self::PATH)));
        $otherPort = "$parsed->scheme://$parsed->host:444";
        self::assertNull($resolver->resolve(new EndpointContext($otherPort, 'GET', self::PATH)));
        $otherScheme = $parsed->scheme === 'https' ? 'http' : 'https';
        self::assertNull($resolver->resolve(new EndpointContext(
            "$otherScheme://$parsed->host:$parsed->port",
            'GET',
            self::PATH,
        )));
    }

    public function testInvalidDocumentFieldsFailInEveryProfile(): void
    {
        $cases = [
            [[], 'origins'],
            [['origins' => []], 'origins'],
            [['origins' => ['first' => self::ORIGINS[0]]], 'origins'],
            [['origins' => self::ORIGINS, 'privateKey' => 'secret'], 'privateKey'],
        ];
        foreach ([
            null, ['https://related.example.net'], 'null', 'http://localhost:8000',
            'HTTPS://related.example.net', 'https://Related.example.net', 'https://related.example.net:443',
            'https://related.example.net/', 'https://related.example.net?query', 'https://related.example.net#fragment',
            'https://user@related.example.net', 'https://127.0.0.1', 'https://[::1]',
            'https://related.example.net:65536', "https://related.example.net\r\n", '-----BEGIN PRIVATE KEY-----',
        ] as $invalid) {
            $cases[] = [['origins' => [$invalid]], 'origins.0'];
        }
        foreach (ValidationProfile::cases() as $profile) {
            foreach ($cases as [$fields, $path]) {
                $document = Standard::WebAuthn->provide($fields);
                $result = Standard::WebAuthn->validate($document, profile: $profile);
                self::assertFalse($result->isValid());
                self::assertSame($path, $result->issues[0]->path);
            }
        }
    }

    /** @return iterable<string, array{string, ValidationProfile, string}> */
    public static function malformedOrigins(): iterable
    {
        $origins = [
            'ftp://example.com', 'https://project.example.com/', 'http://web?query',
            'https://localhost#fragment', 'http://user:password@web',
            'http://web:0', 'https://web:65536', 'http://[::zz]', 'http://127.1', "https://web\r\n",
        ];
        foreach (ValidationProfile::cases() as $profile) {
            foreach ($origins as $origin) {
                foreach (['static', 'dynamic'] as $mode) {
                    yield "$profile->value $mode $origin" => [$origin, $profile, $mode];
                }
            }
        }
    }

    #[DataProvider('malformedOrigins')]
    public function testMalformedOrigin(string $origin, ValidationProfile $profile, string $mode): void
    {
        $config = Configuration::fromArray(['endpoints' => [
            Standard::WebAuthn->value => ['enabled' => true, 'origins' => self::ORIGINS],
        ]]);
        $this->expectException(InvalidArgumentException::class);
        if ($mode === 'static') {
            PublicationPlan::fromConfiguration($config, $origin, profile: $profile);
        } else {
            Endpoint::discovery($config->documents[Standard::WebAuthn->value], $origin, $profile);
        }
    }

    public function testDisabledByDefault(): void
    {
        $config = Configuration::fromArray(['endpoints' => ['webauthn' => ['origins' => self::ORIGINS]]]);
        self::assertSame([], $config->documents);
        self::assertSame([], PublicationPlan::fromConfiguration($config, 'https://example.com')->files);
    }

    public function testRedirectModeIsUnavailable(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Endpoint::redirect(Route::WebAuthn, 'https://example.net/proof.json');
    }
}
