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

final class DidWebTest extends TestCase
{
    private const string PATH = '/.well-known/did.json';
    private const string BASE = 'https://identity.example.com';
    private const string DID = 'did:web:identity.example.com';

    /** @return iterable<string, array{string, string, string, ValidationProfile}> */
    public static function origins(): iterable
    {
        $cases = [
            'HTTPS default' => [self::BASE, self::DID, 'strict'],
            'HTTPS explicit default' => [self::BASE . ':443', self::DID, 'strict'],
            'HTTPS encoded default' => [self::BASE, self::DID . '%3A443', 'strict'],
            'HTTPS custom' => [self::BASE . ':8443', self::DID . '%3A8443', 'strict'],
            'HTTPS max port' => [self::BASE . ':65535', self::DID . '%3A65535', 'strict'],
            'origin case' => ['HTTPS://Identity.Example.Com:443', self::DID, 'strict'],
            'HTTP default' => ['http://identity.example.com', self::DID, 'preview'],
            'HTTP explicit default' => ['http://identity.example.com:80', self::DID, 'preview'],
            'HTTP encoded default' => ['http://identity.example.com', self::DID . '%3A80', 'preview'],
            'HTTP custom' => ['http://identity.example.com:8080', self::DID . '%3A8080', 'preview'],
            'HTTP port 443' => ['http://identity.example.com:443', self::DID . '%3A443', 'preview'],
            'local HTTPS' => ['https://identity.test', 'did:web:identity.test', 'preview'],
            'local Docker' => ['http://web:8080', 'did:web:web%3A8080', 'preview'],
            'localhost' => ['http://localhost', 'did:web:localhost', 'preview'],
            'IPv4 HTTP' => ['http://127.0.0.1:8080', self::DID, 'reject'],
            'IPv4 HTTPS' => ['https://192.0.2.1', self::DID, 'reject'],
            'IPv6 HTTP' => ['http://[::1]:8080', self::DID, 'reject'],
            'IPv6 HTTPS' => ['https://[2001:db8::1]', self::DID, 'reject'],
            'credentials' => ['https://user@identity.example.com', self::DID, 'malformed'],
            'path' => [self::BASE . '/', self::DID, 'malformed'],
            'query' => [self::BASE . '?q=1', self::DID, 'malformed'],
            'fragment' => [self::BASE . '#id', self::DID, 'malformed'],
            'overflow' => [self::BASE . ':65536', self::DID, 'malformed'],
            'invalid host' => ['https://bad..example.com', self::DID, 'malformed'],
            'ambiguous IP' => ['https://127.1', self::DID, 'malformed'],
            'wrong scheme' => ['ftp://identity.example.com', self::DID, 'malformed'],
        ];
        foreach (ValidationProfile::cases() as $profile) {
            foreach ($cases as $name => [$origin, $id, $policy]) {
                yield "$profile->value $name" => [$origin, $id, $policy, $profile];
            }
        }
    }

    #[DataProvider('origins')]
    public function testPublicationMatrix(string $origin, string $id, string $policy, ValidationProfile $profile): void
    {
        $standard = Standard::DidWeb;
        $fields = self::document($id);
        $config = self::configuration($fields);
        $http = static fn() => Endpoint::discovery($config->documents[$standard->value], $origin, $profile);
        $static = static fn() => PublicationPlan::fromConfiguration($config, $origin, profile: $profile);
        if ($policy === 'malformed') {
            $diagnose = static fn() => $standard->publicationOriginIssue($origin, $profile);
            foreach ([$http, $static, $diagnose] as $publish) {
                try {
                    $publish();
                    self::fail('Malformed origins must fail.');
                } catch (InvalidArgumentException $error) {
                    self::assertStringContainsString('valid host and port', $error->getMessage());
                }
            }

            return;
        }

        $expected = match (true) {
            $policy === 'strict' => null,
            $policy === 'reject', $profile === ValidationProfile::Strict => Severity::Error,
            default => Severity::Warning,
        };
        self::assertSame($expected, $standard->publicationOriginIssue($origin, $profile)?->severity);
        if ($expected === Severity::Error) {
            foreach ([$http, $static] as $publish) {
                try {
                    $publish();
                    self::fail('Prohibited origins must fail.');
                } catch (InvalidDocument $error) {
                    self::assertSame('invalid_origin', $error->issue->code);
                }
            }

            return;
        }

        $canonical = Origin::fromString($origin)->canonical();
        $resolver = new EndpointResolver([$canonical => [$http()]]);
        $file = $static()->files[substr(self::PATH, 1)];
        $get = $resolver->resolve(new EndpointContext($origin, 'GET', self::PATH));
        self::assertNotNull($get);
        self::assertSame(200, $get->statusCode);
        self::assertSame([
            'Content-Type' => ['application/json'],
            'Cache-Control' => ['no-store'],
            'Access-Control-Allow-Origin' => ['*'],
        ], $get->headers);
        self::assertSame('application/json', $file->mediaType);
        self::assertSame($file->body, $get->body);
        self::assertSame($fields, json_decode($get->body, true, flags: \JSON_THROW_ON_ERROR));
        self::assertSame('', $resolver->resolve(new EndpointContext($origin, 'HEAD', self::PATH))?->body);
        self::assertSame(405, $resolver->resolve(new EndpointContext($origin, 'POST', self::PATH))?->statusCode);
        self::assertNull($resolver->resolve(new EndpointContext($origin, 'GET', self::PATH . '/extra')));
        self::assertNull($resolver->resolve(new EndpointContext($origin, 'GET', '/user/did.json')));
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

    public function testExactIdentifiersAndSecretsAreCheckedInBothModes(): void
    {
        $valid = self::document(self::DID);
        $withPrivateKey = $valid;
        $withPrivateKey['verificationMethod'][0]['publicKeyJwk']['d'] = null;
        $withSymmetricKey = $valid;
        $withSymmetricKey['verificationMethod'][0]['publicKeyJwk'] = ['kty' => 'oct', 'k' => 'AQ'];
        $cases = [
            [['id' => self::DID . '%3a8443'], 'invalid_did'],
            [['id' => self::DID . '%3A65536'], 'invalid_did'],
            [['id' => self::DID . ':alice'], 'invalid_did'],
            [['id' => self::DID . '?query'], 'invalid_did'],
            [['id' => self::DID . '#key'], 'invalid_did'],
            [['id' => 'did:web:127.0.0.1'], 'invalid_did'],
            [['id' => 'did:web:%5B%3A%3A1%5D'], 'invalid_did'],
            [['id' => 'did:web:Identity.example.com'], 'invalid_did'],
            [['id' => self::DID . '%3A8443'], 'origin_mismatch'],
            [['id' => 'did:web:other.example.com'], 'origin_mismatch'],
            [self::document(self::DID, self::DID . '%3A443'), 'id_mismatch'],
            [['authentication' => [self::DID . '%3A443#key-1']] + $valid, 'invalid_method_reference'],
            [['authentication' => ['#key-1']] + $valid, 'invalid_method_reference'],
            [['verificationMethod' => [$valid['verificationMethod'][0], $valid['verificationMethod'][0]]] + $valid,
                'invalid_method_id'],
            [['privateKeyJwk' => []] + $valid, 'unknown_field'],
            [$withPrivateKey, 'private_jwk'],
            [$withSymmetricKey, 'private_jwk'],
        ];
        foreach (ValidationProfile::cases() as $profile) {
            foreach ($cases as [$fields, $code]) {
                $config = self::configuration($fields);
                $document = $config->documents[Standard::DidWeb->value];
                $publishers = [
                    static fn() => Endpoint::discovery($document, self::BASE, $profile),
                    static fn() => PublicationPlan::fromConfiguration($config, self::BASE, profile: $profile),
                ];
                foreach ($publishers as $publish) {
                    try {
                        $publish();
                        self::fail('Invalid documents must fail.');
                    } catch (InvalidDocument $error) {
                        self::assertSame($code, $error->issue->code);
                    }
                }
            }
        }
    }

    public function testDisabledByDefaultAndRedirectUnavailable(): void
    {
        $config = Configuration::fromArray(['endpoints' => ['did.json' => ['id' => self::DID]]]);
        self::assertSame([], PublicationPlan::fromConfiguration($config, self::BASE)->files);
        self::assertSame(Route::DidWeb, Route::match(self::PATH));
        $this->expectException(InvalidArgumentException::class);
        Endpoint::redirect(Route::DidWeb, self::BASE . '/did.json');
    }

    /** @param array<string, mixed> $fields */
    private static function configuration(array $fields): Configuration
    {
        return Configuration::fromArray(['endpoints' => ['did.json' => ['enabled' => true] + $fields]]);
    }

    /**
     * @return array{id: string, verificationMethod: list<array{id: string, type: string, controller: string,
     *     publicKeyJwk: array{kty: string, crv: string, x: string}}>, authentication: list<string>}
     */
    private static function document(string $id, ?string $controller = null): array
    {
        return [
            'id' => $id,
            'verificationMethod' => [[
                'id' => $id . '#key-1',
                'type' => 'JsonWebKey2020',
                'controller' => $controller ?? $id,
                'publicKeyJwk' => [
                    'kty' => 'OKP',
                    'crv' => 'Ed25519',
                    'x' => '0-e2i2_Ua1S5HbTYnVB0lj2Z2ytXu2-tYmDFf8f5NjU',
                ],
            ]],
            'authentication' => [$id . '#key-1'],
        ];
    }
}
