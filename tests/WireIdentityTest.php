<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Wire\IdentityMatch;
use Alianet\WellKnown\Wire\JsonDocumentParser;
use Alianet\WellKnown\Wire\Model\JsonValue;
use Alianet\WellKnown\Wire\ParseCode;
use Alianet\WellKnown\Wire\ParseContext;
use Alianet\WellKnown\Wire\ParseOutcome;
use Alianet\WellKnown\Wire\ParseResult;
use DateTimeImmutable;
use LogicException;
use PHPUnit\Framework\TestCase;

final class WireIdentityTest extends TestCase
{
    private const string URL = 'https://example.org';
    private const string DID = 'did:web:example.org%3A443:user';
    private const array SERVER = [
        'issuer' => 'https://example.org/%61/', 'authorization_endpoint' => self::URL . '/authorize',
        'token_endpoint' => self::URL . '/token', 'response_types_supported' => ['code'],
    ];
    private const array OPENID = self::SERVER + [
        'subject_types_supported' => ['public'], 'jwks_uri' => self::URL . '/keys',
        'id_token_signing_alg_values_supported' => ['RS256'],
    ];

    public function testFullDiscoveryAndExactMatch(): void
    {
        $data = self::OPENID + [
            'scopes_supported' => ['openid'], 'response_modes_supported' => ['query'],
            'grant_types_supported' => ['authorization_code', 'urn:openid:params:grant-type:ciba'],
            'token_endpoint_auth_methods_supported' => ['private_key_jwt'],
            'token_endpoint_auth_signing_alg_values_supported' => ['RS256'],
            'acr_values_supported' => ['urn:example:acr'], 'claims_supported' => ['sub'],
            'display_values_supported' => ['page'], 'claim_types_supported' => ['normal'],
            'claims_locales_supported' => ['pl'], 'ui_locales_supported' => ['pl'],
            'backchannel_token_delivery_modes_supported' => ['poll', 'ping', 'push'],
            'backchannel_authentication_request_signing_alg_values_supported' => ['ES256'],
            'extension' => ['nested' => true],
        ];
        foreach (['id_token', 'request_object', 'userinfo'] as $name) {
            $data[$name . '_encryption_alg_values_supported'] = ['RSA-OAEP'];
            $data[$name . '_encryption_enc_values_supported'] = ['A128GCM'];
            $data[$name . '_signing_alg_values_supported'] = ['RS256'];
        }
        foreach (['userinfo_endpoint', 'registration_endpoint', 'service_documentation', 'op_policy_uri',
            'op_tos_uri', 'end_session_endpoint', 'check_session_iframe', 'backchannel_authentication_endpoint'] as $name) {
            $data[$name] = self::URL . '/' . $name;
        }
        foreach (['claims_parameter_supported', 'request_parameter_supported', 'request_uri_parameter_supported',
            'require_request_uri_registration', 'frontchannel_logout_supported', 'frontchannel_logout_session_supported',
            'backchannel_logout_supported', 'backchannel_logout_session_supported', 'backchannel_user_code_parameter_supported'] as $flag) {
            $data[$flag] = true;
        }
        $result = self::read(Standard::OpenId, $data);
        self::assertSame(ParseOutcome::Parsed, $result->outcome);
        $model = $result->value();
        self::assertTrue($model?->member('extension')?->member('nested')?->scalar());
        self::assertSame(IdentityMatch::Matched, IdentityMatch::compare(Standard::OpenId, $model, self::SERVER['issuer']));
        foreach (['/%61', '/a/', '/%61//'] as $path) {
            self::assertSame(IdentityMatch::Mismatched, IdentityMatch::compare(Standard::OpenId, $model, self::URL . $path));
        }
        self::assertSame(IdentityMatch::Unchecked, IdentityMatch::compare(Standard::OpenId, $model, null));
    }

    public function testPublisherProfiles(): void
    {
        foreach ([
            [Standard::OpenId, ['issuer' => self::URL] + self::OPENID],
            [Standard::OAuthServer, ['issuer' => self::URL] + self::SERVER],
            [Standard::OAuthResource, ['resource' => self::URL]], [Standard::DidWeb, ['id' => 'did:web:example.org']],
            [Standard::Jwks, ['keys' => [['kty' => 'RSA', 'n' => 'AQID', 'e' => 'AQAB']]]],
        ] as [$standard, $fields]) {
            foreach (ValidationProfile::cases() as $profile) {
                $rendered = $standard->render($standard->provide($fields), profile: $profile);
                $context = new ParseContext(new DateTimeImmutable('@0'), 'v1', 1, mediaType: explode(';', $rendered->mediaType)[0]);
                $result = (new JsonDocumentParser($standard, $profile))->parse($rendered->body, $context);
                self::assertSame(ParseOutcome::Parsed, $result->outcome, $standard->value);
            }
        }
    }

    public function testResourceLanguageTags(): void
    {
        foreach (ValidationProfile::cases() as $profile) {
            foreach (['en-a' => false, 'x' => false, 'en-US' => true, 'pl' => true, 'en-u-ca-gregory' => true] as $tag => $valid) {
                $data = ['resource' => self::URL, 'resource_name#' . $tag => 'Example'];
                $result = self::read(Standard::OAuthResource, $data, $profile);
                self::assertSame($valid ? ParseOutcome::Parsed : ParseOutcome::Invalid, $result->outcome);
            }
        }
    }

    public function testOAuth(): void
    {
        $server = self::SERVER + [
            'mtls_endpoint_aliases' => ['token_endpoint' => self::URL], 'require_pushed_authorization_requests' => true,
            'pushed_authorization_request_endpoint' => self::URL, 'protected_resources' => [self::URL],
            'authorization_details_types_supported' => ['payment'], 'dpop_signing_alg_values_supported' => ['ES256'],
            'signed_metadata' => 'eyJhbGciOiJSUzI1NiJ9.eyJpc3MiOiJhIn0.AQID',
        ];
        self::assertSame(ParseOutcome::Parsed, self::read(Standard::OAuthServer, $server)->outcome);
        $resource = ['resource' => self::URL . '?x=1', 'resource_name#pl' => 'API', 'bearer_methods_supported' => []];
        self::assertSame(ParseOutcome::Parsed, self::read(Standard::OAuthResource, $resource)->outcome);
        $local = ['issuer' => 'http://localhost:9000'] + self::SERVER;
        self::assertSame(ParseOutcome::Invalid, self::read(Standard::OAuthServer, $local)->outcome);
        self::assertSame(ParseOutcome::Parsed, self::read(Standard::OAuthServer, $local, ValidationProfile::Development)->outcome);
        foreach ([
            [Standard::OAuthServer, ['issuer' => self::URL . '?x'] + self::SERVER],
            [Standard::OAuthServer, ['require_pushed_authorization_requests' => true] + self::SERVER],
            [Standard::OAuthServer, ['mtls_endpoint_aliases' => ['token_endpoint' => false]] + self::SERVER],
            [Standard::OAuthServer, ['token_endpoint_auth_methods_supported' => ['private_key_jwt']] + self::SERVER],
            [Standard::OAuthResource, ['resource_name#pl' => false] + $resource],
            [Standard::OAuthResource, ['signed_metadata' => 'x.y'] + $resource],
            [Standard::OpenId, self::SERVER],
            [Standard::OpenId, ['id_token_signing_alg_values_supported' => ['ES256']] + self::OPENID],
            [Standard::OpenId, ['backchannel_token_delivery_modes_supported' => ['poll']] + self::OPENID],
            [Standard::OpenId, ['frontchannel_logout_supported' => 'true'] + self::OPENID],
            [Standard::OpenId, ['request_object_encryption_alg_values_supported' => [2]] + self::OPENID],
        ] as [$standard, $data]) {
            self::assertSame(ParseOutcome::Invalid, self::read($standard, $data)->outcome);
        }
    }

    public function testKeys(): void
    {
        $ec = ['kty' => 'EC', 'crv' => 'secp256k1', 'x' => 'AQID', 'y' => 'AQID'];
        $keys = [$ec + ['ext' => true, 'iat' => 1, 'revoked' => ['revoked_at' => 2], 'x5c' => ['+/8=']],
            ['kty' => 'OKP', 'crv' => 'Ed25519', 'x' => 'AQID', 'use' => 'sig', 'key_ops' => ['verify']],
            ['kty' => 'AKP', 'alg' => 'ML-DSA-44', 'pub' => 'AQID']];
        self::assertSame(ParseOutcome::Parsed, self::read(Standard::Jwks, ['keys' => $keys])->outcome);
        $result = self::read(Standard::Jwks, ['keys' => [...$keys, ['kty' => 'future']]]);
        self::assertSame(ParseOutcome::Parsed, $result->outcome);
        self::assertSame(ParseCode::UnsupportedKeyType, $result->diagnostics[0]->code);
        self::assertCount(3, $result->jwkSet()?->keys() ?? []);
        foreach ([['x' => '=='], ['key_ops' => ['verify', 'verify']], ['use' => 'enc', 'key_ops' => ['verify']],
            ['exp' => '1'], ['x5c' => ['-_8']], ['kid' => 2]] as $bad) {
            self::assertSame([], self::read(Standard::Jwks, ['keys' => [$bad + $ec]])->jwkSet()?->keys());
        }
    }

    public function testNoPrivateDataEscapes(): void
    {
        $marker = 'synthetic-sensitive-marker';
        foreach (['d', 'p', 'q', 'dp', 'dq', 'qi', 'oth', 'priv', 'k'] as $field) {
            $key = ['kty' => 'future', $field => $marker];
            $this->rejected(Standard::Jwks, ['keys' => [['kty' => 'future'], $key]], $marker);
            $this->rejected(Standard::DidWeb, ['id' => self::DID, 'authentication' => [[
                'type' => 'JsonWebKey', 'id' => self::DID . '#key', 'controller' => self::DID, 'publicKeyJwk' => $key,
            ]]], $marker);
        }
        $this->rejected(Standard::OpenId, self::OPENID + ['extra' => ['kty' => 'oct', 'k' => $marker]], $marker);
        $this->rejected(Standard::DidWeb, ['id' => self::DID, 'privateKeyPem' => $marker], $marker);
        $private = 'z3u2RDonZ81AFKiw8QCPKcsyg8Yy2MmYQNxfBn51SS2QmMiw';
        $this->rejected(Standard::DidWeb, ['id' => self::DID, 'publicKeyMultibase' => $private], $private);
    }

    public function testPemNamesAndValuesInEveryIdentityProfile(): void
    {
        foreach (ValidationProfile::cases() as $profile) {
            foreach ([Standard::OpenId, Standard::OAuthServer, Standard::OAuthResource, Standard::Jwks, Standard::DidWeb] as $standard) {
                $base = match ($standard) {
                    Standard::OpenId => self::OPENID,
                    Standard::OAuthServer => self::SERVER,
                    Standard::OAuthResource => ['resource' => self::URL],
                    Standard::Jwks => ['keys' => []],
                    default => ['id' => self::DID],
                };
                $parser = new JsonDocumentParser($standard, $profile);
                $context = new ParseContext(new DateTimeImmutable('@0'), 'test', 1);
                foreach (['PRIVATE KEY-----', 'private key-----', 'PrIvAtE KeY-----'] as $marker) {
                    $secret = 'synthetic-' . $marker;
                    foreach ([[$secret => 'safe'], ['ordinary' => $secret], [$secret => ['safe' => true]]] as $extension) {
                        foreach ([0, 10] as $depth) {
                            $nested = $extension;
                            for ($i = 0; $i < $depth; ++$i) {
                                $nested = ['nested' => [$nested]];
                            }
                            $bytes = json_encode($base + ['extension' => $nested], \JSON_THROW_ON_ERROR);
                            foreach ([$bytes, str_replace($marker, '\\u0050' . substr($marker, 1), $bytes)] as $wire) {
                                $result = $parser->parse($wire, $context);
                                self::assertSame(ParseOutcome::Invalid, $result->outcome);
                                self::assertNull($result->value());
                                self::assertContains(ParseCode::PrivateKey, array_column($result->diagnostics, 'code'));
                                $diagnostics = json_encode($result->diagnostics, \JSON_THROW_ON_ERROR);
                                self::assertStringNotContainsString('synthetic-', $diagnostics);
                                self::assertStringNotContainsString($marker, $diagnostics);
                                self::assertStringNotContainsString('ordinary', $diagnostics);
                            }
                        }
                    }
                }
                $public = ['extension' => ['ordinary' => '-----BEGIN PUBLIC KEY-----', 'publicKeyJwk' => [
                    'kty' => 'OKP', 'crv' => 'Ed25519', 'x' => str_repeat('A', 43),
                ]]];
                self::assertSame(ParseOutcome::Parsed, self::read($standard, $base + $public, $profile)->outcome);
                foreach ([['kty' => 'oct', 'k' => 'synthetic'], ['kty' => 'RSA', 'd' => 'synthetic']] as $key) {
                    $result = self::read($standard, $base + ['extension' => $key], $profile);
                    self::assertSame(ParseOutcome::Invalid, $result->outcome);
                    self::assertNull($result->value());
                }
            }
        }
    }

    public function testDid(): void
    {
        $method = ['type' => 'Multikey', 'id' => self::DID . '#key', 'controller' => 'did:example:other',
            'publicKeyMultibase' => 'z6MkeTG3bFFSLYVU7VqhgZxqr6YzpaGrQtFMh1uvqGy1vDnP'];
        $document = ['id' => self::DID, '@context' => ['https://www.w3.org/ns/did/v1', ['extra' => self::URL]],
            'controller' => ['did:example:other'], 'alsoKnownAs' => [self::URL],
            'service' => [['id' => self::DID . '#svc', 'type' => ['Example'], 'serviceEndpoint' => [self::URL, ['uri' => self::URL]]]],
            'authentication' => [$method, 'did:example:other#key'], 'assertionMethod' => [self::DID . '#key']];
        $result = self::read(Standard::DidWeb, $document, mime: 'application/did+ld+json');
        self::assertSame(ParseOutcome::Parsed, $result->outcome);
        self::assertSame(IdentityMatch::Matched, IdentityMatch::compare(Standard::DidWeb, $result->value(), self::DID));
        self::assertSame(IdentityMatch::Mismatched, IdentityMatch::compare(Standard::DidWeb, $result->value(), strtolower(self::DID)));
        foreach ([['@context' => []], ['service' => [['id' => '#bad']]], ['authentication' => [$method + ['publicKeyJwk' => []]]]] as $bad) {
            self::assertSame(ParseOutcome::Invalid, self::read(Standard::DidWeb, $bad + $document)->outcome);
        }
        self::assertSame(ParseOutcome::Invalid, self::read(Standard::DidWeb, ['id' => self::DID], mime: 'application/did+ld+json')->outcome);
    }

    /** @param array<string,mixed> $fields */
    private function rejected(Standard $standard, array $fields, string $marker): void
    {
        foreach (ValidationProfile::cases() as $profile) {
            $result = self::read($standard, $fields, $profile);
            self::assertSame(ParseOutcome::Invalid, $result->outcome);
            self::assertNull($result->value());
            self::assertSame($result->safeDiagnostics(), $result->__debugInfo());
            $dump = json_encode($result, \JSON_THROW_ON_ERROR);
            try {
                serialize($result);
                self::fail('Serialization must fail.');
            } catch (LogicException $exception) {
                self::assertStringNotContainsString($marker, $dump . (string) $exception . var_export($result, true));
            }
        }
    }

    /**
     * @param array<string,mixed> $fields
     * @return ParseResult<JsonValue|null>
     */
    private static function read(Standard $standard, array $fields, ValidationProfile $profile = ValidationProfile::Strict, ?string $mime = null): ParseResult
    {
        $context = new ParseContext(new DateTimeImmutable('@0'), 'v1', 1, mediaType: $mime);

        return (new JsonDocumentParser($standard, $profile))->parse(json_encode($fields, \JSON_THROW_ON_ERROR), $context);
    }
}
