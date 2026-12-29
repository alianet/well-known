<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\InvalidDocument;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Endpoint;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResolver;
use Alianet\WellKnown\Wire\JsonDocumentParser;
use Alianet\WellKnown\Wire\ParseContext;
use Alianet\WellKnown\Wire\ParseOutcome;
use PHPUnit\Framework\TestCase;

final class SsfConfigurationTest extends TestCase
{
    private const string ORIGIN = 'https://auth.example.com';
    private const array SERVER = [
        'issuer' => self::ORIGIN . '/Tenant/',
        'spec_version' => '1_0',
    ];

    public function testIssuerPathAndRoundTrip(): void
    {
        $standard = Standard::SsfConfiguration;
        $fields = self::SERVER + [
            'delivery_methods_supported' => ['urn:ietf:rfc:8935', 'urn:ietf:rfc:8936'],
            'authorization_schemes' => [['spec_urn' => 'urn:ietf:rfc:6749']],
            'default_subjects' => 'NONE',
            'critical_subject_members' => ['user'],
            'configuration_endpoint' => self::ORIGIN . '/streams',
            'jwks_uri' => 'https://keys.example.com/set',
        ];
        $document = $standard->provide($fields);
        foreach (ValidationProfile::cases() as $profile) {
            $endpoint = Endpoint::discovery($document, self::ORIGIN, $profile);
            $resolver = new EndpointResolver([self::ORIGIN => [$endpoint]]);
            $path = '/.well-known/ssf-configuration/Tenant';
            $get = $resolver->resolve(new EndpointContext(self::ORIGIN, 'GET', $path));
            self::assertNotNull($get);
            self::assertJsonStringEqualsJsonString(json_encode($fields, \JSON_THROW_ON_ERROR), $get->body);
            $wire = (new JsonDocumentParser($standard, $profile))->parse($get->body, new ParseContext());
            self::assertSame(ParseOutcome::Parsed, $wire->outcome);
            self::assertNull($resolver->resolve(new EndpointContext(self::ORIGIN, 'GET', '/Tenant' . $standard->path())));
            self::assertNull($resolver->resolve(new EndpointContext('https://other.example', 'GET', $path)));
        }

        $this->expectException(InvalidDocument::class);
        $standard->publicationPath($document, 'https://other.example');
    }

    public function testVersionLabelsRoundTripAcrossProfiles(): void
    {
        $standard = Standard::SsfConfiguration;
        foreach (ValidationProfile::cases() as $profile) {
            $parser = new JsonDocumentParser($standard, $profile);
            foreach (['1_0', '1_0-ID1', '1_0-ID2', '1_0-ID3'] as $version) {
                $fields = ['spec_version' => $version] + self::SERVER;
                $body = $standard->render($standard->provide($fields), profile: $profile)->body;
                self::assertJsonStringEqualsJsonString(json_encode($fields, \JSON_THROW_ON_ERROR), $body);
                self::assertSame(ParseOutcome::Parsed, $parser->parse($body, new ParseContext())->outcome);
            }
            $invalid = '{"issuer":"https://example.com","spec_version":"1_0-ID"}';
            self::assertSame(ParseOutcome::Invalid, $parser->parse($invalid, new ParseContext())->outcome);
        }
    }

    public function testEmptyListsAndLocalIssuer(): void
    {
        $standard = Standard::SsfConfiguration;
        $fields = ['issuer' => 'http://transmitter:8080'];
        $document = $standard->provide($fields + [
            'delivery_methods_supported' => [],
            'critical_subject_members' => [],
            'authorization_schemes' => [],
        ]);
        self::assertFalse($standard->validate($document)->isValid());
        foreach ([ValidationProfile::Development, ValidationProfile::Testing] as $profile) {
            $body = $standard->render($document, profile: $profile)->body;
            self::assertSame($fields, json_decode($body, true, flags: \JSON_THROW_ON_ERROR));
        }
    }

    public function testEncodedSizeLimit(): void
    {
        $standard = Standard::SsfConfiguration;
        $fields = self::SERVER + ['critical_subject_members' => ['x']];
        $size = \strlen($standard->render($standard->provide($fields))->body);
        $fields['critical_subject_members'][0] .= str_repeat('x', 262144 - $size);
        self::assertSame(262144, \strlen($standard->render($standard->provide($fields))->body));
        $fields['critical_subject_members'][0] .= 'x';
        self::assertFalse($standard->validate($standard->provide($fields))->isValid());
    }

    public function testRejectedMetadata(): void
    {
        $standard = Standard::SsfConfiguration;
        foreach ([
            [],
            ['issuer' => self::ORIGIN . '?query'],
            ['spec_version' => '1_0-ID'] + self::SERVER,
            ['spec_version' => '1_0-ID0'] + self::SERVER,
            ['spec_version' => '1_0-ID1extra'] + self::SERVER,
            self::SERVER + ['status_endpoint' => 'http://example.com/status'],
            self::SERVER + ['jwks_uri' => 'https://secret@example.com/keys'],
            self::SERVER + ['default_subjects' => 'all'],
            self::SERVER + ['authorization_schemes' => [['spec_urn' => 'https://example.com']]],
            self::SERVER + ['delivery_methods_supported' => ['urn:ietf:rfc:8935', 'urn:example:custom']],
            self::SERVER + ['critical_subject_members' => ["user\nname"]],
            self::SERVER + ['critical_subject_members' => ['-----BEGIN PRIVATE KEY-----']],
        ] as $fields) {
            foreach (ValidationProfile::cases() as $profile) {
                $result = $standard->validate($standard->provide($fields), profile: $profile);
                self::assertFalse($result->isValid());
                self::assertStringNotContainsString('BEGIN PRIVATE KEY', serialize($result));
            }
        }
        $parser = new JsonDocumentParser($standard);
        $bytes = '{"issuer":"https://example.com","delivery_methods_supported":[]}';
        self::assertSame(ParseOutcome::Invalid, $parser->parse($bytes, new ParseContext())->outcome);
    }
}
