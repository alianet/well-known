<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\Configuration;
use Alianet\WellKnown\Document\InvalidDocument;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Endpoint;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResolver;
use Alianet\WellKnown\StaticPublishing\PublicationPlan;
use Alianet\WellKnown\Wire\JsonDocumentParser;
use Alianet\WellKnown\Wire\ParseContext;
use Alianet\WellKnown\Wire\ParseOutcome;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DiscoveryTest extends TestCase
{
    private const ORIGIN = 'https://example.test';
    private const AGENT_SKILL = [
        'id' => 'echo',
        'name' => 'Echo',
        'description' => 'Echoes input.',
        'tags' => ['echo'],
    ];
    private const AGENT_CARD = [
        'name' => 'Example',
        'description' => 'Provides an echo service.',
        'version' => '1.0',
        'supportedInterfaces' => [[
            'url' => self::ORIGIN . '/rpc',
            'protocolBinding' => 'JSONRPC',
            'protocolVersion' => '1.0',
        ]],
        'defaultInputModes' => ['text/plain', 'application/vnd.example+json; profile="echo profile"'],
        'defaultOutputModes' => ['text/plain; charset=utf-8'],
        'skills' => [self::AGENT_SKILL],
    ];
    private const SERVER = [
        'issuer' => self::ORIGIN,
        'authorization_endpoint' => self::ORIGIN . '/authorize',
        'token_endpoint' => self::ORIGIN . '/token',
        'response_types_supported' => ['code'],
    ];

    /** @return iterable<string, array{Standard, array<string, mixed>, ValidationProfile}> */
    public static function scopeProfiles(): iterable
    {
        foreach (self::profiles() as $name => [$standard, $fields]) {
            if (!\in_array($standard, [Standard::OAuthServer, Standard::OpenId, Standard::OAuthResource], true)) {
                continue;
            }

            if ($standard !== Standard::OAuthResource) {
                $fields['response_types_supported'] = ['code', 'code id_token'];
            }
            foreach (ValidationProfile::cases() as $profile) {
                yield "$name $profile->value" => [$standard, $fields, $profile];
            }
        }
    }

    /** @param array<string, mixed> $fields */
    #[DataProvider('scopeProfiles')]
    public function testInvalidScopeBlocksPublication(Standard $standard, array $fields, ValidationProfile $profile): void
    {
        $parser = new JsonDocumentParser($standard, $profile);
        foreach (['a"b', 'a\\b', 'a b', ' a', 'a ', '', "a\0", "a\n", "\t", "\x7f", 'café'] as $token) {
            foreach ([[$token], ['openid', $token]] as $tokens) {
                $fields['scopes_supported'] = $tokens;
                $document = $standard->provide($fields);
                $config = Configuration::fromArray(['endpoints' => [$standard->value => ['enabled' => true] + $fields]]);
                $path = 'scopes_supported.' . array_key_last($tokens);
                $code = $token === '' ? 'string_required' : 'invalid_format';
                $validation = $standard->validate($document, profile: $profile);
                self::assertFalse($validation->isValid());
                self::assertSame($path, $validation->issues[0]->path);
                self::assertSame($code, $validation->issues[0]->code);
                $wire = $parser->parse(json_encode($fields, \JSON_THROW_ON_ERROR), new ParseContext());
                self::assertSame(ParseOutcome::Invalid, $wire->outcome);

                foreach ([
                    static fn() => $standard->render($document, profile: $profile),
                    static fn() => PublicationPlan::fromConfiguration($config, self::ORIGIN, profile: $profile),
                    static fn() => Endpoint::discovery($document, self::ORIGIN, $profile),
                ] as $publish) {
                    try {
                        $publish();
                        self::fail("Published invalid $path");
                    } catch (InvalidDocument $error) {
                        self::assertSame($path, $error->issue->path);
                        self::assertSame($code, $error->issue->code);
                    }
                }
            }
        }
    }

    /** @param array<string, mixed> $fields */
    #[DataProvider('scopeProfiles')]
    public function testScopeRoundTrip(Standard $standard, array $fields, ValidationProfile $profile): void
    {
        $fields['scopes_supported'] = ['openid', 'books:read', '!#[]~'];
        $config = Configuration::fromArray(['endpoints' => [$standard->value => ['enabled' => true] + $fields]]);
        $plan = PublicationPlan::fromConfiguration($config, self::ORIGIN, profile: $profile);
        $body = $plan->files[substr($standard->path(), 1)]->body;
        $endpoint = Endpoint::discovery($standard->provide($fields), self::ORIGIN, $profile);
        $resolver = new EndpointResolver([self::ORIGIN => [$endpoint]]);
        $response = $resolver->resolve(new EndpointContext(self::ORIGIN, 'GET', $standard->path()));
        self::assertSame(200, $response?->statusCode);
        self::assertSame($body, $response->body);
        $decoded = json_decode($body, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);
        self::assertSame($fields['scopes_supported'], $decoded['scopes_supported']);
        if (isset($fields['response_types_supported'])) {
            self::assertSame($fields['response_types_supported'], $decoded['response_types_supported']);
        }
        $wire = (new JsonDocumentParser($standard, $profile))->parse($body, new ParseContext());
        self::assertSame(ParseOutcome::Parsed, $wire->outcome);

        $fields['scopes_supported'] = [];
        $empty = $standard->provide($fields);
        if ($standard === Standard::OAuthServer) {
            self::assertSame('list_required', $standard->validate($empty, profile: $profile)->issues[0]->code);
        } else {
            self::assertStringNotContainsString('scopes_supported', $standard->render($empty, profile: $profile)->body);
        }
    }

    public function testProtectedResourceProfileRejectsQueryBearingIdentifiers(): void
    {
        $standard = Standard::OAuthResource;
        $document = $standard->provide(['resource' => self::ORIGIN . '/api?representation=json']);

        self::assertFalse($standard->validate($document)->isValid());
        $this->expectException(InvalidDocument::class);
        $standard->render($document);
    }

    public function testOAuthJwtClientAuthenticationRequiresSigningAlgorithms(): void
    {
        $standard = Standard::OAuthServer;
        $key = 'token_endpoint_auth_signing_alg_values_supported';
        foreach (['private_key_jwt' => 'RS256', 'client_secret_jwt' => 'HS256'] as $method => $algorithm) {
            $fields = self::SERVER + ['token_endpoint_auth_methods_supported' => [$method]];
            self::assertFalse($standard->validate($standard->provide($fields))->isValid());
            self::assertFalse($standard->validate($standard->provide($fields + [$key => []]))->isValid());
            $unsigned = $standard->provide($fields + [$key => [$algorithm, 'none']]);
            self::assertFalse($standard->validate($unsigned)->isValid());
            $valid = $fields + [$key => [$algorithm]];
            $document = $standard->provide($valid);
            self::assertTrue($standard->validate($document)->isValid());
            self::assertSame($valid, json_decode($standard->render($document)->body, true, flags: \JSON_THROW_ON_ERROR));
        }
    }

    /** @return iterable<string, array{Standard, array<string, mixed>, string}> */
    public static function profiles(): iterable
    {
        yield 'OAuth server' => [Standard::OAuthServer, self::SERVER, 'application/json'];
        yield 'OAuth resource' => [Standard::OAuthResource, ['resource' => self::ORIGIN], 'application/json'];
        yield 'OIDC' => [Standard::OpenId, self::SERVER + [
            'jwks_uri' => self::ORIGIN . '/.well-known/jwks.json',
            'subject_types_supported' => ['public'],
            'id_token_signing_alg_values_supported' => ['RS256'],
        ], 'application/json'];
        yield 'public JWK' => [Standard::Jwks, [
            'keys' => [['kty' => 'RSA', 'n' => 'AQID', 'e' => 'AQAB']],
        ], 'application/jwk-set+json'];
        yield 'WebAuthn' => [Standard::WebAuthn, ['origins' => ['https://related.test:8443']], 'application/json'];
        yield 'A2A' => [Standard::AgentCard, self::AGENT_CARD, 'application/json'];
        yield 'API catalog' => [Standard::ApiCatalog, [
            'anchor' => self::ORIGIN . '/.well-known/api-catalog',
            'urls' => [self::ORIGIN . '/api'],
        ], 'application/linkset+json; profile="https://www.rfc-editor.org/info/rfc9727"'];
        yield 'funding' => [Standard::Funding, ['url' => self::ORIGIN . '/funding.json'], 'text/plain'];
        yield 'NodeInfo' => [Standard::NodeInfo, ['urls' => [self::ORIGIN . '/nodeinfo/2.1']], 'application/json'];
        yield 'AT Protocol' => [Standard::Atproto, ['did' => 'did:plc:ewvi7nxzyoun6zhxrhs64oiz'], 'text/plain'];
        yield 'Apple merchant API' => [Standard::AppleMerchant, ['content' => "0123456789abcdef\r\n"], 'text/plain'];
        yield 'Apple merchant portal' => [
            Standard::AppleMerchantTxt,
            ['content' => "0123456789abcdef\r\n"],
            'text/plain',
        ];
        yield 'Microsoft' => [Standard::Microsoft, [
            'associatedApplications' => [['applicationId' => '8a90bbbf-e053-4b13-9982-aaf66f51e33b']],
        ], 'application/json'];
    }

    /** @param array<string, mixed> $fields */
    #[DataProvider('profiles')]
    public function testStaticAndDynamicPreviewsServeTheSameDocument(
        Standard $standard,
        array $fields,
        string $mime,
    ): void {
        $origin = 'http://web:8080';
        $id = $standard->id();
        $path = $standard->path();
        $fields = match ($standard) {
            Standard::OAuthServer, Standard::OpenId => ['issuer' => $origin] + $fields,
            Standard::OAuthResource => ['resource' => $origin] + $fields,
            Standard::ApiCatalog => ['anchor' => $origin . $path] + $fields,
            default => $fields,
        };
        $configuration = Configuration::fromArray(['endpoints' => [$id => ['enabled' => true] + $fields]]);

        foreach ([ValidationProfile::Development, ValidationProfile::Testing] as $profile) {
            $plan = PublicationPlan::fromConfiguration($configuration, $origin, profile: $profile);
            $endpoint = Endpoint::discovery($configuration->documents[$id], $origin, $profile);
            $result = (new EndpointResolver([$origin => [$endpoint]]))->resolve(
                new EndpointContext($origin, 'GET', $path),
            );

            self::assertNotNull($result);
            self::assertSame([$mime], $result->headers['Content-Type']);
            self::assertSame($plan->files[substr($path, 1)]->body, $result->body);
        }
    }

    /** @param array<string, mixed> $fields */
    #[DataProvider('profiles')]
    public function testStaticPlanAndHttpServeSameDocument(Standard $standard, array $fields, string $mime): void
    {
        $endpoint = $standard->id();
        $origin = match ($standard) {
            Standard::Atproto => 'https://handle.example.com',
            Standard::Microsoft, Standard::WebAuthn => 'https://publisher.example.com',
            default => self::ORIGIN,
        };
        $path = $standard->path();
        $settings = ['endpoints' => [$endpoint => $fields]];
        self::assertSame([], Configuration::fromArray($settings)->documents);
        $settings['endpoints'][$endpoint]['enabled'] = true;
        $configuration = Configuration::fromArray($settings);
        $document = $configuration->documents[$endpoint];
        self::assertTrue($standard->validate($document)->isValid());
        self::assertFalse($standard->validate($standard->provide([]))->isValid());
        $plan = PublicationPlan::fromConfiguration($configuration, $origin);
        $file = $plan->files[substr($path, 1)];

        $resolver = new EndpointResolver([$origin => [Endpoint::discovery($document, $origin)]]);
        $result = $resolver->resolve(new EndpointContext($origin, 'GET', $path));
        self::assertNotNull($result);
        self::assertSame(200, $result->statusCode);
        self::assertSame([$mime], $result->headers['Content-Type']);
        self::assertSame($mime, $file->mediaType);
        self::assertSame($file->body, $result->body);
        self::assertSame('', $resolver->resolve(new EndpointContext($origin, 'HEAD', $path))?->body);
        self::assertSame(405, $resolver->resolve(new EndpointContext($origin, 'POST', $path))?->statusCode);

        $expected = match ($standard) {
            Standard::AppleMerchant, Standard::AppleMerchantTxt => $fields['content'],
            Standard::Atproto => $fields['did'],
            Standard::Funding => self::ORIGIN . "/funding.json\n",
            Standard::ApiCatalog => [
                'linkset' => [['anchor' => $fields['anchor'], 'item' => [['href' => self::ORIGIN . '/api']]]],
            ],
            Standard::NodeInfo => ['links' => [[
                'rel' => 'http://nodeinfo.diaspora.software/ns/schema/2.1',
                'href' => self::ORIGIN . '/nodeinfo/2.1',
            ]]],
            Standard::AgentCard => $fields + ['capabilities' => []],
            default => $fields,
        };
        if (\is_array($expected)) {
            self::assertEquals($expected, json_decode($result->body, true, flags: \JSON_THROW_ON_ERROR));
        } else {
            self::assertSame($expected, $result->body);
        }
    }

    public function testAgentCardPublishesAnObjectAtTheExactPathForItsOrigin(): void
    {
        $document = Standard::AgentCard->provide(self::AGENT_CARD);
        $resolver = new EndpointResolver([self::ORIGIN => [Endpoint::discovery($document, self::ORIGIN)]]);
        $path = '/.well-known/agent-card.json';
        $result = $resolver->resolve(new EndpointContext(self::ORIGIN, 'GET', $path));
        self::assertNotNull($result);
        self::assertStringContainsString('"capabilities":{}', $result->body);
        self::assertSame(['no-store'], $result->headers['Cache-Control']);
        self::assertArrayNotHasKey('Access-Control-Allow-Origin', $result->headers);
        self::assertNull($resolver->resolve(new EndpointContext('https://other.test', 'GET', $path)));
        self::assertNull($resolver->resolve(new EndpointContext(self::ORIGIN, 'GET', $path . '/')));
        self::assertNull($resolver->resolve(new EndpointContext(self::ORIGIN, 'GET', '/.well-known/agent.json')));
    }

    public function testIssuerAndResourcePathsUseExactConfiguredRoutes(): void
    {
        $server = array_replace(self::SERVER, ['issuer' => self::ORIGIN . '/tenant/a/']);
        $oidc = $server + [
            'jwks_uri' => self::ORIGIN . '/keys',
            'subject_types_supported' => ['public'],
            'id_token_signing_alg_values_supported' => ['RS256'],
        ];
        $resolver = new EndpointResolver([self::ORIGIN => [
            Endpoint::discovery(Standard::OpenId->provide($oidc), self::ORIGIN),
            Endpoint::discovery(Standard::OAuthServer->provide($server), self::ORIGIN),
            Endpoint::discovery(Standard::OAuthServer->provide(self::SERVER), self::ORIGIN),
            Endpoint::discovery(
                Standard::OAuthResource->provide(['resource' => self::ORIGIN . '/api']),
                self::ORIGIN,
            ),
        ]]);
        $paths = [
            '/tenant/a/.well-known/openid-configuration' => 'issuer',
            '/.well-known/oauth-authorization-server/tenant/a' => 'issuer',
            '/.well-known/oauth-protected-resource/api' => 'resource',
            '/.well-known/oauth-authorization-server' => 'issuer',
        ];
        foreach ($paths as $path => $member) {
            $result = $resolver->resolve(new EndpointContext(self::ORIGIN, 'GET', $path));
            self::assertNotNull($result);
            $body = json_decode($result->body, true, flags: \JSON_THROW_ON_ERROR);
            $identifier = match ($path) {
                '/.well-known/oauth-authorization-server' => self::ORIGIN,
                '/.well-known/oauth-protected-resource/api' => self::ORIGIN . '/api',
                default => self::ORIGIN . '/tenant/a/',
            };
            self::assertIsArray($body);
            self::assertSame($identifier, $body[$member]);
            self::assertNull($resolver->resolve(new EndpointContext('https://other.test', 'GET', $path)));
        }

        $unknownPaths = [
            '/.well-known/openid-configuration/tenant/a',
            '/tenant/a/.well-known/oauth-authorization-server',
            '/.well-known/oauth-authorization-server/tenant%2Fa',
            '/unconfigured/.well-known/openid-configuration',
            '/.well-known/acme-challenge/token',
        ];
        foreach ($unknownPaths as $path) {
            self::assertNull($resolver->resolve(new EndpointContext(self::ORIGIN, 'GET', $path)));
        }
    }

    public function testStaticPlanRejectsPathScopedMetadata(): void
    {
        $configuration = Configuration::fromArray(['endpoints' => [
            Standard::OAuthResource->value => ['enabled' => true, 'resource' => self::ORIGIN . '/api'],
        ]]);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Use HTTP publishing');

        PublicationPlan::fromConfiguration($configuration, self::ORIGIN);
    }

    public function testHttpRejectsDocumentBoundToAnotherOrigin(): void
    {
        $endpoint = Endpoint::discovery(Standard::OAuthServer->provide(self::SERVER), self::ORIGIN);
        $this->expectException(InvalidArgumentException::class);

        new EndpointResolver(['https://other.test' => [$endpoint]]);
    }

    public function testInvalidIdentifiersAndOrigins(): void
    {
        $invalidPaths = ['/../api', '/api//path', '/api%2fother', '/api?query', '/api#fragment', '/.well-known/api'];
        foreach ($invalidPaths as $path) {
            $document = Standard::OAuthResource->provide(['resource' => self::ORIGIN . $path]);
            self::assertFalse(Standard::OAuthResource->validate($document)->isValid(), $path);
        }
        foreach (['http://related.test', 'https://related.test/', 'https://user@related.test'] as $origin) {
            $document = Standard::WebAuthn->provide(['origins' => [$origin]]);
            self::assertFalse(Standard::WebAuthn->validate($document)->isValid(), $origin);
        }

        $this->expectException(InvalidDocument::class);
        Endpoint::discovery(Standard::OAuthServer->provide(self::SERVER), 'https://other.test');
    }

    /** @return iterable<string, array{Standard, array<string, mixed>, string}> */
    public static function invalidProfiles(): iterable
    {
        yield 'bad Apple proof' => [
            Standard::AppleMerchant,
            ['content' => '-----BEGIN PRIVATE KEY-----'],
            'invalid_proof',
        ];
        yield 'hex-encoded private key marker' => [
            Standard::AppleMerchant,
            ['content' => bin2hex('-----BEGIN PRIVATE KEY-----')],
            'invalid_proof',
        ];
        yield 'bad AT DID' => [Standard::Atproto, ['did' => 'did:plc:a'], 'invalid_did'];
        yield 'bad funding URL' => [Standard::Funding, ['url' => "https://example.test/x%0a"], 'invalid_https_url'];
        yield 'bad Microsoft ID' => [
            Standard::Microsoft,
            ['associatedApplications' => [['applicationId' => 'placeholder']]],
            'invalid_application_id',
        ];
        yield 'unsafe API target' => [
            Standard::ApiCatalog,
            ['anchor' => self::ORIGIN . '/.well-known/api-catalog', 'urls' => ['https://user@example.test/api']],
            'invalid_https_url',
        ];
        yield 'bad NodeInfo URL' => [Standard::NodeInfo, ['urls' => ['http://example.test/2.1']], 'invalid_https_url'];
        yield 'unsupported A2A binding' => [
            Standard::AgentCard,
            ['supportedInterfaces' => [['protocolVersion' => '0.3', 'protocolBinding' => 'JSONRPC']]],
            'unsupported_binding',
        ];
        yield 'A2A invalid input mode' => [
            Standard::AgentCard,
            ['defaultInputModes' => ['plain']] + self::AGENT_CARD,
            'invalid_format',
        ];
        yield 'A2A wildcard output mode' => [
            Standard::AgentCard,
            ['defaultOutputModes' => ['text/*']] + self::AGENT_CARD,
            'invalid_format',
        ];
        yield 'A2A duplicate skill identifier' => [
            Standard::AgentCard,
            ['skills' => [self::AGENT_SKILL, self::AGENT_SKILL]] + self::AGENT_CARD,
            'duplicate_skill_id',
        ];
        yield 'A2A unsafe interface URL' => [
            Standard::AgentCard,
            ['supportedInterfaces' => [[
                'url' => 'https://user@example.test/rpc',
                'protocolBinding' => 'JSONRPC',
                'protocolVersion' => '1.0',
            ]]] + self::AGENT_CARD,
            'invalid_https_url',
        ];
        yield 'A2A private key marker' => [
            Standard::AgentCard,
            ['description' => '-----BEGIN OPENSSH PRIVATE KEY-----'] + self::AGENT_CARD,
            'private_key',
        ];
        yield 'missing RS256' => [Standard::OpenId, self::SERVER + [
            'jwks_uri' => self::ORIGIN . '/keys',
            'subject_types_supported' => ['public'],
            'id_token_signing_alg_values_supported' => ['ES256'],
        ], 'rs256_required'];
        yield 'unsupported inline keys' => [Standard::OAuthServer, self::SERVER + ['jwks' => []], 'unknown_field'];
    }

    /** @param array<string, mixed> $fields */
    #[DataProvider('invalidProfiles')]
    public function testInvalidProfileFailsBeforeStaticPublication(
        Standard $standard,
        array $fields,
        string $code,
    ): void {
        $configuration = Configuration::fromArray(['endpoints' => [
            $standard->value => ['enabled' => true] + $fields,
        ]]);
        self::assertSame($code, $standard->validate($configuration->documents[$standard->value])->issues[0]->code);

        $this->expectException(InvalidDocument::class);
        PublicationPlan::fromConfiguration($configuration, self::ORIGIN);
    }

    public function testPrivateJwkMembersNeverRender(): void
    {
        $standard = Standard::Jwks;
        $rsa = ['kty' => 'RSA', 'n' => 'AQID', 'e' => 'AQAB'];
        $keys = [['kty' => 'oct', 'k' => 'AQID'], ['kty' => 'EC', 'd' => null], ['kty' => 'OKP', 'd' => 'AQID']];
        foreach (['d', 'p', 'q', 'dp', 'dq', 'qi', 'oth'] as $privateMember) {
            $keys[] = $rsa + [$privateMember => null];
        }

        foreach ($keys as $key) {
            $document = $standard->provide(['keys' => [$rsa, $key]]);
            self::assertSame('private_jwk', $standard->validate($document)->issues[0]->code);
            try {
                Endpoint::discovery($document, self::ORIGIN);
                self::fail('Expected publication to fail before the endpoint is configured.');
            } catch (InvalidDocument $error) {
                self::assertSame('private_jwk', $error->issue->code);
            }
        }
    }
}
