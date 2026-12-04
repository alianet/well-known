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
use Alianet\WellKnown\Http\Route;
use Alianet\WellKnown\StaticPublishing\PublicationPlan;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AtprotoTest extends TestCase
{
    private const string PATH = '/.well-known/atproto-did';
    private const string ORIGIN = 'https://handle.example.com';
    private const string WEB_DID = 'did:web:identity.example.net';

    /** @return iterable<string, array{string, string, ValidationProfile}> */
    public static function publications(): iterable
    {
        yield 'strict with default port' => [self::ORIGIN, self::WEB_DID, ValidationProfile::Strict];
        yield 'strict with explicit 443' => [self::ORIGIN . ':443', self::WEB_DID, ValidationProfile::Strict];
        yield 'local DID port' => ['http://localhost:8080', 'did:web:localhost%3a8080', ValidationProfile::Development];
        yield 'local DID' => ['http://localhost', 'did:web:localhost', ValidationProfile::Development];
        yield 'test domain' => ['https://handle.test', 'did:web:identity.test', ValidationProfile::Testing];
        yield 'Docker' => ['http://web:8080', self::WEB_DID, ValidationProfile::Development];
        yield 'IPv4' => ['http://127.0.0.1:8080', self::WEB_DID, ValidationProfile::Development];
        yield 'IPv6' => ['http://[::1]:8080', self::WEB_DID, ValidationProfile::Testing];
    }

    #[DataProvider('publications')]
    public function testPublicationParity(string $origin, string $did, ValidationProfile $profile): void
    {
        $standard = Standard::Atproto;
        $fields = ['did' => $did];
        $disabled = Configuration::fromArray(['endpoints' => [$standard->value => $fields]]);
        self::assertSame([], PublicationPlan::fromConfiguration($disabled, $origin, profile: $profile)->files);
        $config = Configuration::fromArray(['endpoints' => [$standard->value => ['enabled' => true] + $fields]]);
        $plan = PublicationPlan::fromConfiguration($config, $origin, profile: $profile);
        $file = $plan->files[substr(self::PATH, 1)];
        $resolver = new EndpointResolver([$origin => [Endpoint::discovery(
            $config->documents[$standard->value],
            $origin,
            $profile,
        )]]);
        $get = $resolver->resolve(new EndpointContext($origin, 'GET', self::PATH));
        self::assertNotNull($get);
        self::assertSame(200, $get->statusCode);
        self::assertSame(['Content-Type' => ['text/plain'], 'Cache-Control' => ['no-store']], $get->headers);
        self::assertSame('text/plain', $file->mediaType);
        self::assertSame($did, $get->body);
        self::assertSame($get->body, $file->body);
        self::assertSame('', $resolver->resolve(new EndpointContext($origin, 'HEAD', self::PATH))?->body);
        self::assertSame(405, $resolver->resolve(new EndpointContext($origin, 'POST', self::PATH))?->statusCode);
        self::assertNull($resolver->resolve(new EndpointContext($origin, 'GET', self::PATH . '/extra')));
        self::assertNull($resolver->resolve(new EndpointContext('https://other.example.com', 'GET', self::PATH)));
        self::assertSame(
            $profile === ValidationProfile::Strict ? null : Severity::Warning,
            $standard->publicationOriginIssue($origin, $profile)?->severity,
        );
    }

    public function testStrictRejectsDevelopmentOrigins(): void
    {
        $origins = [
            'http://handle.example.com',
            self::ORIGIN . ':8443',
            'https://localhost',
            'https://127.0.0.1',
            'https://[::1]',
            'https://handle.test',
            'https://handle.arpa',
            'https://handle.1com',
        ];
        foreach ($origins as $origin) {
            self::assertSame(Severity::Error, Standard::Atproto->publicationOriginIssue($origin)?->severity, $origin);
        }
    }

    public function testStrictRejectsDevelopmentIdentifiersOnProductionOrigin(): void
    {
        foreach (['did:web:localhost', 'did:web:localhost%3A65535', 'did:web:identity.test'] as $did) {
            try {
                Endpoint::discovery(Standard::Atproto->provide(['did' => $did]), self::ORIGIN);
                self::fail('A local DID must require a development or testing profile.');
            } catch (InvalidDocument $error) {
                self::assertSame('invalid_did', $error->issue->code);
            }
        }
    }

    public function testMalformedIdentifiersFailInEveryProfile(): void
    {
        $identifiers = [
            'did:plc:ewvi7nxzyoun6zhxrhs64oi0',
            'did:key:zExample',
            'did:web:Identity.example.net',
            'did:web:identity.example.net:profile',
            'did:web:identity.example.net%3A443',
            'did:web:localhost%3A65536',
            'did:web:localhost%3G8080',
            'did:web:identity.local',
            'did:web:identity.example.net.',
            'did:web:127.0.0.1',
            self::WEB_DID . '?query',
            self::WEB_DID . '#fragment',
            self::WEB_DID . ' ',
            self::WEB_DID . "\r\nInjected: value",
            '-----BEGIN PRIVATE KEY-----',
        ];
        foreach ($identifiers as $did) {
            foreach (ValidationProfile::cases() as $profile) {
                try {
                    Endpoint::discovery(Standard::Atproto->provide(['did' => $did]), self::ORIGIN, $profile);
                    self::fail('An invalid DID must never be published.');
                } catch (InvalidDocument $error) {
                    self::assertSame('did', $error->issue->path);
                }
            }
        }
    }

    public function testDevelopmentDoesNotAcceptMalformedOrigins(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Standard::Atproto->publicationOriginIssue('http://user:password@web:8080', ValidationProfile::Development);
    }

    public function testRedirectModeIsUnavailable(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Endpoint::redirect(Route::Atproto, 'https://other.example.com/did');
    }
}
