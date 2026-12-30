<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\InvalidDocument;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Endpoint;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResolver;
use Alianet\WellKnown\Publication\UnsupportedPublication;
use Alianet\WellKnown\StaticPublishing\PublicationPlan;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class OpenIdFederationTest extends TestCase
{
    private const string ORIGIN = 'https://example.com:8443';
    private const array HEADER = ['alg' => 'RS256', 'kid' => 'one', 'typ' => 'entity-statement+jwt'];
    private const array KEY = ['kty' => 'RSA', 'kid' => 'one', 'n' => 'AQAB', 'e' => 'AQAB'];
    private const array CLAIMS = [
        'iss' => self::ORIGIN . '/',
        'sub' => self::ORIGIN . '/',
        'iat' => 100,
        'exp' => 200,
        'jwks' => ['keys' => [self::KEY]],
    ];

    public function testExpiryAndBinding(): void
    {
        $standard = Standard::OpenIdFederation;
        $token = self::jwt();
        $document = $standard->provide(['content' => $token]);
        $now = new DateTimeImmutable('@199');
        $expiry = new DateTimeImmutable('@200');
        $request = new EndpointContext(self::ORIGIN, 'GET', '/.well-known/openid-federation');
        foreach (ValidationProfile::cases() as $profile) {
            $endpoint = Endpoint::discovery($document, self::ORIGIN, $profile, $now);
            $resolver = new EndpointResolver([self::ORIGIN => [$endpoint]]);
            $result = $resolver->resolve($request, $now);
            self::assertSame($token, $result?->body);
            self::assertSame(['application/entity-statement+jwt'], $result->headers['Content-Type']);
            self::assertSame(503, $resolver->resolve($request, $expiry)?->statusCode);
            self::assertSame('', $resolver->resolve($request, $expiry)->body);
            $expired = Endpoint::discovery($document, self::ORIGIN, $profile, $expiry);
            self::assertSame(503, (new EndpointResolver([self::ORIGIN => [$expired]]))->resolve($request, $expiry)?->statusCode);
            foreach (['https://example.com', 'https://other.example:8443'] as $origin) {
                try {
                    $standard->publicationPath($document, $origin, $profile);
                    self::fail('Accepted a different entity.');
                } catch (InvalidDocument $error) {
                    self::assertSame('origin_mismatch', $error->issue->code);
                }
            }
        }
    }

    public function testTenantPathIsAppendedToTheOriginBeforeTheSuffix(): void
    {
        $standard = Standard::OpenIdFederation;
        $now = new DateTimeImmutable('@150');
        $path = '/tenant/Op/.well-known/openid-federation';
        foreach (['/tenant/Op', '/tenant/Op/'] as $prefix) {
            $id = self::ORIGIN . $prefix;
            $token = self::jwt(['iss' => $id, 'sub' => $id]);
            $document = $standard->provide(['content' => $token]);
            foreach (ValidationProfile::cases() as $profile) {
                self::assertSame($path, $standard->publicationPath($document, self::ORIGIN, $profile));
                $endpoint = Endpoint::discovery($document, self::ORIGIN, $profile, $now);
                $resolver = new EndpointResolver([self::ORIGIN => [$endpoint]]);
                $get = new EndpointContext(self::ORIGIN, 'GET', $path);
                self::assertSame($token, $resolver->resolve($get, $now)?->body);
                self::assertSame(503, $resolver->resolve($get, new DateTimeImmutable('@200'))?->statusCode);
                foreach ([$standard->path(), '/tenant/other' . $standard->path(), $standard->path() . '/tenant/Op'] as $other) {
                    self::assertNull($resolver->resolve(new EndpointContext(self::ORIGIN, 'GET', $other), $now));
                }
                try {
                    PublicationPlan::path($standard, $document, self::ORIGIN, $profile);
                    self::fail('Static publication cannot move a tenant document to the root.');
                } catch (UnsupportedPublication $error) {
                    self::assertSame('unsupported_static_path', $error->issue->code);
                }
            }
        }
    }

    public function testUnsafeOrMismatchedTenantPaths(): void
    {
        $standard = Standard::OpenIdFederation;
        foreach (['/../op', '/a//b', '/%2f', '/.well-known/op', '/op?', '/op#', '/op/./test'] as $path) {
            $id = self::ORIGIN . $path;
            $document = $standard->provide(['content' => self::jwt(['iss' => $id, 'sub' => $id])]);
            foreach (ValidationProfile::cases() as $profile) {
                self::assertFalse($standard->validate($document, new DateTimeImmutable('@150'), $profile)->isValid());
            }
        }
        $token = self::jwt(['iss' => self::ORIGIN . '/a', 'sub' => self::ORIGIN . '/b']);
        $this->expectException(InvalidDocument::class);
        $standard->publicationPath($standard->provide(['content' => $token]), self::ORIGIN);
    }

    public function testLocalTransport(): void
    {
        $standard = Standard::OpenIdFederation;
        foreach (['http://app:8080', 'http://localhost', 'http://[::1]', 'http://127.0.0.1'] as $id) {
            $document = $standard->provide(['content' => self::jwt(['iss' => $id, 'sub' => $id])]);
            foreach (ValidationProfile::cases() as $profile) {
                $result = $standard->validate($document, new DateTimeImmutable('@150'), $profile);
                self::assertSame($profile !== ValidationProfile::Strict, $result->isValid());
                self::assertSame('invalid_origin', $result->issues[0]->code);
            }
        }
    }

    public function testOptionalClaimsPreserveJsonTypes(): void
    {
        $standard = Standard::OpenIdFederation;
        $now = new DateTimeImmutable('@150');
        $mark = ['trust_mark_type' => 'https://example.org/certified', 'trust_mark' => 'e30.e30.YWJj'];
        $token = self::jwt([
            'authority_hints' => ['https://example.org:8443/tenant'],
            'metadata' => ['federation_entity' => (object) [], 'custom' => ['flag' => false, 'extension' => ['value' => null]]],
            'trust_marks' => [$mark],
        ]);
        $invalid = [
            ['authority_hints' => []],
            ['trust_anchor_hints' => []],
            ['authority_hints' => null],
            ['authority_hints' => (object) ['0' => 'https://example.org']],
            ['authority_hints' => ['https://example.org', 'relative']],
            ['authority_hints' => ['https://example.org/?query']],
            ['metadata' => []],
            ['metadata' => ['federation_entity' => null]],
            ['metadata' => ['federation_entity' => []]],
            ['metadata' => ['custom' => ['flag' => false, 'name' => null]]],
            ['trust_marks' => (object) []],
            ['trust_marks' => [$mark, ['trust_mark' => $mark['trust_mark']]]],
            ['trust_marks' => [['trust_mark_type' => $mark['trust_mark_type']]]],
            ['trust_marks' => [['trust_mark_type' => null] + $mark]],
            ['trust_marks' => [['trust_mark' => false] + $mark]],
        ];
        foreach (ValidationProfile::cases() as $profile) {
            self::assertSame($token, $standard->render($standard->provide(['content' => $token]), $now, $profile)->body);
            foreach ($invalid as $claims) {
                $jwt = self::jwt($claims);
                $result = $standard->validate($standard->provide(['content' => $jwt]), $now, $profile);
                self::assertFalse($result->isValid());
                self::assertStringNotContainsString($jwt, json_encode($result->issues, \JSON_THROW_ON_ERROR));
            }
        }
    }

    public function testClaimDiagnosticsIdentifyTheProblem(): void
    {
        $standard = Standard::OpenIdFederation;
        $now = new DateTimeImmutable('@150');
        foreach ([
            [['authority_hints' => []], [], 'invalid_hints'],
            [['metadata' => ['openid_provider' => ['issuer' => null]]], [], 'invalid_metadata'],
            [['trust_marks' => [['trust_mark' => 'x']]], [], 'invalid_marks'],
            [['crit' => ['custom']], [], 'unsupported_claim'],
            [['jwks' => ['keys' => (object) []]], [], 'invalid_keys'],
            [['jwks' => ['keys' => [self::KEY + ['d' => 'x']]]], [], 'invalid_json'],
            // Paths below come from the token, so these stay generic.
            [[], ['SECRET-MARKER' => true], 'invalid_jwt'],
            [[], ['kid' => 'two'], 'invalid_jwt'],
        ] as [$claims, $header, $code]) {
            $issue = $standard->validate($standard->provide(['content' => self::jwt($claims, $header)]), $now)->issues[0];
            self::assertSame([$code, 'content'], [$issue->code, $issue->path]);
        }
    }

    public function testLimitsAndInvalidTokens(): void
    {
        $standard = Standard::OpenIdFederation;
        $now = new DateTimeImmutable('@150');
        $token = self::jwt();
        $limit = str_pad($token, 65536, 'A');
        $secret = 'SECRET-MARKER';
        $invalid = [
            $limit . 'A', $token . "\n", $token . '.extra', 'a.b', substr($token, 0, -4), $token . '=',
            self::jwt([], ['typ' => 'JWT']), self::jwt([], ['alg' => 'none']), self::jwt([], ['alg' => 'HS256']),
            self::jwt([], ['kid' => 'two']), self::jwt([], [$secret => true]), self::jwt(['crit' => ['custom']]),
            self::jwt(['sub' => 'https://another.example']), self::jwt(['iat' => 150]), self::jwt(['exp' => 150]),
            self::jwt(['iat' => '100']), self::jwt(['exp' => null]), self::jwt(['jwks' => null]),
            self::jwt(['jwks' => ['keys' => [self::KEY, self::KEY]]]),
            self::jwt(['jwks' => ['keys' => [self::KEY + ['d' => $secret]]]]),
            self::jwt(['metadata' => ['nested' => ['privateKey' => $secret]]]),
            self::jwt(['metadata' => ['pem' => '-----BEGIN PRIVATE KEY-----']]),
        ];
        foreach (ValidationProfile::cases() as $profile) {
            self::assertSame($limit, $standard->render($standard->provide(['content' => $limit]), $now, $profile)->body);
            foreach ($invalid as $input) {
                $result = $standard->validate($standard->provide(['content' => $input]), $now, $profile);
                self::assertFalse($result->isValid());
                $diagnostic = json_encode($result->issues, \JSON_THROW_ON_ERROR);
                self::assertStringNotContainsString($secret, $diagnostic);
                self::assertStringNotContainsString($input, $diagnostic);
            }
        }
    }

    /**
     * @param array<string, mixed> $claims
     * @param array<string, mixed> $header
     */
    private static function jwt(array $claims = [], array $header = []): string
    {
        $encode = static fn(mixed $value): string => rtrim(strtr(base64_encode(json_encode($value, \JSON_THROW_ON_ERROR)), '+/', '-_'), '=');

        return $encode($header + self::HEADER) . '.' . $encode($claims + self::CLAIMS) . '.YWJj';
    }
}
