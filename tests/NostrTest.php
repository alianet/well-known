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

final class NostrTest extends TestCase
{
    private const string PATH = '/.well-known/nostr.json';
    private const string BASE = 'https://identity.example.com';
    private const string KEY = 'b0635d6a9851d3aed0cd6c495b282167acf761729078d975fc341b22650b07b9';

    /** @return iterable<string, array{string, ?string, bool, ValidationProfile}> */
    public static function origins(): iterable
    {
        $cases = [
            [self::BASE, self::BASE, true],
            ['HTTPS://Identity.Example.Com:443', self::BASE, true],
            [self::BASE . ':8443', self::BASE . ':8443', false],
            ['http://identity.example.com', 'http://identity.example.com', false],
            ['HTTP://Identity.Example.Com:80', 'http://identity.example.com', false],
            ['http://identity.example.com:443', 'http://identity.example.com:443', false],
            ['https://identity.test', 'https://identity.test', false],
            ['https://localhost', 'https://localhost', false],
            ['http://localhost:8080', 'http://localhost:8080', false],
            ['https://web:8443', 'https://web:8443', false],
            ['http://web:8080', 'http://web:8080', false],
            ['https://192.0.2.1:443', 'https://192.0.2.1', false],
            ['http://127.0.0.1:8080', 'http://127.0.0.1:8080', false],
            ['https://[2001:DB8::1]:443', 'https://[2001:db8::1]', false],
            ['http://[::1]:8080', 'http://[::1]:8080', false],
            ['https://user@identity.example.com', null, false],
            [self::BASE . '/', null, false],
            [self::BASE . '?name=alice', null, false],
            [self::BASE . '#id', null, false],
            [self::BASE . ':0', null, false],
            [self::BASE . ':65536', null, false],
            ['https://bad..example.com', null, false],
            ['https://127.1', null, false],
            ['https://[::zzz]', null, false],
            ['ftp://identity.example.com', null, false],
        ];
        foreach (ValidationProfile::cases() as $profile) {
            foreach ($cases as [$origin, $canonical, $strict]) {
                yield "$profile->value $origin" => [$origin, $canonical, $strict, $profile];
            }
        }
    }

    #[DataProvider('origins')]
    public function testPublicationMatrix(
        string $origin,
        ?string $canonical,
        bool $strict,
        ValidationProfile $profile,
    ): void {
        $standard = Standard::Nostr;
        $config = self::configuration([
            'names' => ['_' => self::KEY, 'alice-1.test' => self::KEY, '0' => self::KEY, '01' => self::KEY],
            'relays' => [self::KEY => ['wss://Relay.Example.Com:443/path', 'ws://[::1]:8080']],
        ]);
        $static = static fn() => PublicationPlan::fromConfiguration($config, $origin, profile: $profile);
        $http = static fn() => Endpoint::discovery($config->documents[$standard->value], $origin, $profile);
        if ($canonical === null) {
            $diagnose = static fn() => $standard->publicationOriginIssue($origin, $profile);
            foreach ([$static, $http, $diagnose] as $attempt) {
                try {
                    $attempt();
                    self::fail('Malformed origins must fail.');
                } catch (InvalidArgumentException $error) {
                    self::assertStringContainsString('valid host and port', $error->getMessage());
                }
            }

            return;
        }

        $expected = match (true) {
            $strict => null,
            $profile === ValidationProfile::Strict => Severity::Error,
            default => Severity::Warning,
        };
        self::assertSame($expected, $standard->publicationOriginIssue($origin, $profile)?->severity);
        self::assertSame($canonical, Origin::fromString($origin)->canonical());
        if ($expected === Severity::Error) {
            foreach ([$static, $http] as $attempt) {
                try {
                    $attempt();
                    self::fail('Strict publication must reject the origin.');
                } catch (InvalidDocument $error) {
                    self::assertSame('invalid_origin', $error->issue->code);
                }
            }

            return;
        }

        $file = $static()->files[substr(self::PATH, 1)];
        $resolver = new EndpointResolver([$canonical => [$http()]]);
        $get = $resolver->resolve(new EndpointContext($origin, 'GET', self::PATH, 'name=alice-1.test'));
        self::assertNotNull($get);
        self::assertSame(200, $get->statusCode);
        self::assertSame([
            'Content-Type' => ['application/json'],
            'Cache-Control' => ['no-store'],
            'Access-Control-Allow-Origin' => ['*'],
        ], $get->headers);
        self::assertSame($file->mediaType, $get->headers['Content-Type'][0]);
        self::assertSame($file->body, $get->body);
        foreach (['', 'name=Alice-1.test', 'name=unknown', 'name=0&name=_', 'name=%ZZ'] as $query) {
            self::assertEquals($get, $resolver->resolve(new EndpointContext($origin, 'GET', self::PATH, $query)));
        }

        $head = $resolver->resolve(new EndpointContext($origin, 'HEAD', self::PATH, 'name=_'));
        self::assertSame(200, $head?->statusCode);
        self::assertSame($get->headers, $head->headers);
        self::assertSame('', $head->body);
        $post = $resolver->resolve(new EndpointContext($origin, 'POST', self::PATH));
        self::assertSame(405, $post?->statusCode);
        self::assertSame(['GET, HEAD'], $post->headers['Allow']);
        self::assertNull($resolver->resolve(new EndpointContext($origin, 'GET', self::PATH . '/extra')));
        self::assertNull($resolver->resolve(new EndpointContext($origin, 'GET', '/.well-known/Nostr.json')));
        self::assertNull($resolver->resolve(new EndpointContext('https://other.example.com', 'GET', self::PATH)));
        $authority = Origin::fromString($origin);
        $wrongScheme = $authority->scheme === 'https' ? 'http' : 'https';
        $wrongPort = $authority->port === 8443 ? 8444 : 8443;
        self::assertNull($resolver->resolve(
            new EndpointContext("$wrongScheme://$authority->host:$authority->port", 'GET', self::PATH),
        ));
        self::assertNull($resolver->resolve(
            new EndpointContext("$authority->scheme://$authority->host:$wrongPort", 'GET', self::PATH),
        ));
    }

    public function testRendererPreservesExactNamesKeysAndRelayUrls(): void
    {
        $standard = Standard::Nostr;
        $fields = [
            'names' => ['0' => self::KEY, '1' => self::KEY, '01' => self::KEY, '_' => self::KEY],
            'relays' => [self::KEY => ['wss://Relay.Example.Com:443/exact%2fpath']],
        ];
        $body = $standard->render($standard->provide($fields))->body;
        self::assertSame($fields, json_decode($body, true, flags: \JSON_THROW_ON_ERROR));
        self::assertStringStartsWith('{"names":{"0":', $body);
        self::assertSame(
            '{"names":{}}' . "\n",
            $standard->render($standard->provide(['names' => []]))->body,
        );
        self::assertStringStartsWith(
            '{"names":{"0":',
            $standard->render($standard->provide(['names' => ['0' => self::KEY, '1' => self::KEY]]))->body,
        );
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function invalidDocuments(): iterable
    {
        yield 'missing names' => [[], 'object_required'];
        yield 'names wrong type' => [['names' => 'alice'], 'object_required'];
        foreach (['Alice', '', 'a+b', 'alice@example.com', 'alice%2F', "alice\n", 'álîce'] as $index => $name) {
            yield "invalid name $index" => [['names' => [$name => self::KEY]], 'invalid_name'];
        }

        foreach ([strtoupper(self::KEY), 'npub1example', 'nsec1example', self::KEY . '0', 123, null] as $index => $key) {
            yield "invalid key $index" => [['names' => ['alice' => $key]], 'invalid_public_key'];
        }

        $fields = ['names' => ['alice' => self::KEY]];
        yield 'unknown secret field' => [$fields + ['secretKey' => self::KEY], 'unknown_field'];
        yield 'invalid relay map' => [$fields + ['relays' => null], 'object_required'];
        yield 'invalid relay key' => [$fields + ['relays' => [strtoupper(self::KEY) => []]], 'invalid_public_key'];
        yield 'invalid relay list' => [$fields + ['relays' => [self::KEY => 'wss://relay.example.com']], 'list_required'];
        $urls = [
            'https://relay.example.com', 'wss://user:pass@relay.example.com', 'wss://relay.example.com/#fragment',
            'wss://relay.example.com:65536', 'wss://[::broken]', 'wss:///path', 'wss://relay.example.com/%0a',
            "wss://relay.example.com/\r\nX-Test: yes",
        ];
        foreach ($urls as $index => $url) {
            yield "invalid relay URL $index" => [$fields + ['relays' => [self::KEY => [$url]]], 'invalid_relay'];
        }
    }

    /** @param array<string, mixed> $fields */
    #[DataProvider('invalidDocuments')]
    public function testInvalidStructureFailsInBothModesAndAllProfiles(array $fields, string $code): void
    {
        $config = self::configuration($fields);
        $document = $config->documents[Standard::Nostr->value];
        foreach (ValidationProfile::cases() as $profile) {
            self::assertFalse(Standard::Nostr->validate($document, profile: $profile)->isValid());
            $static = static fn() => PublicationPlan::fromConfiguration($config, self::BASE, profile: $profile);
            $http = static fn() => Endpoint::discovery($document, self::BASE, $profile);
            foreach ([$static, $http] as $attempt) {
                try {
                    $attempt();
                    self::fail('Invalid documents must fail in every profile.');
                } catch (InvalidDocument $error) {
                    self::assertSame($code, $error->issue->code);
                }
            }
        }
    }

    public function testDisabledByDefaultAndCannotRedirect(): void
    {
        $config = Configuration::fromArray(['endpoints' => ['nostr.json' => ['names' => ['_' => self::KEY]]]]);
        self::assertSame([], PublicationPlan::fromConfiguration($config, self::BASE)->files);
        self::assertNull((new EndpointResolver())->resolve(new EndpointContext(self::BASE, 'GET', self::PATH)));
        self::assertSame(Route::Nostr, Route::match(self::PATH));

        $this->expectException(InvalidArgumentException::class);
        Endpoint::redirect(Route::Nostr, self::BASE . '/nostr.json');
    }

    /** @param array<string, mixed> $fields */
    private static function configuration(array $fields): Configuration
    {
        return Configuration::fromArray(['endpoints' => ['nostr.json' => ['enabled' => true] + $fields]]);
    }
}
