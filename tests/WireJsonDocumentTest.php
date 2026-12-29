<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Tests\Fixtures\DocumentFixtures;
use Alianet\WellKnown\Wire\JsonDocumentParser;
use Alianet\WellKnown\Wire\Model\JsonKind;
use Alianet\WellKnown\Wire\ParseCode;
use Alianet\WellKnown\Wire\ParseContext;
use Alianet\WellKnown\Wire\ParseLimits;
use Alianet\WellKnown\Wire\ParseOutcome;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class WireJsonDocumentTest extends TestCase
{
    private const string REL = 'http://nodeinfo.diaspora.software/ns/schema/';
    private const string ATTESTATION = '{"attestation_parser_version":1,"attestation_version":"22","privacy_policy":"https://example.org",'
        . '"ownership_token":"sample","issued_seconds_since_epoch":1,"expiry_seconds_since_epoch":2,"enrollment_id":"sample","platform_attestations":[{"x":true}]}';

    public function testPublisherRoundTripsAndExtensions(): void
    {
        $fixtures = DocumentFixtures::valid();
        $file = ['mediaType' => 'application/json'];
        $url = 'https://example.org/api';
        $card = [
            'name' => 'Example', 'version' => '78.9', 'description' => 'Example service',
            'defaultInputModes' => ['text/plain'], 'defaultOutputModes' => ['text/plain'],
            'supportedInterfaces' => [['url' => $url, 'protocolBinding' => 'JSONRPC', 'protocolVersion' => '1.0']],
            'skills' => [['id' => 'test', 'name' => 'Test', 'description' => 'Test skill', 'tags' => ['test']]],
        ];
        foreach ([
            [Standard::AppleAssociation, $fixtures['apple-app-site-association']],
            [Standard::Gpc, $fixtures['gpc.json']],
            [Standard::AssetLinks, $fixtures['assetlinks.json']],
            [Standard::AgentCard, $card],
            [Standard::ApiCatalog, ['anchor' => 'https://example.org/.well-known/api-catalog', 'urls' => [$url]]],
            [Standard::NodeInfo, ['urls' => [$url]]],
            [Standard::MatrixClient, ['homeserver' => $url, 'identity_server' => $url]],
            [Standard::MatrixServer, ['server' => '[2001:db8::1]:8448']],
            [Standard::WebAuthn, ['origins' => ['https://example.org']]],
            [Standard::Nostr, ['names' => ['0' => str_repeat('a', 64)], 'relays' => [str_repeat('a', 64) => ['wss://example.org']]]],
            [Standard::Microsoft, ['associatedApplications' => [['applicationId' => '12345678-0000-0000-0000-123456789012']]]],
            [Standard::TdmRep, ['rules' => [['location' => '/*', 'tdm-reservation' => 1, 'tdm-policy' => $url]]]],
            [Standard::TrafficAdvice, ['entries' => [['user_agent' => '*', 'fraction' => 0.25]]]],
            [Standard::Terraform, ['services' => ['modules.v1' => './api', 'login.v1' => ['authz' => '/authorize', 'token' => '/token', 'client' => 'sample', 'ports' => [10000, 10100]]]]],
            [Standard::OpenResourceDiscovery, ['openResourceDiscoveryV1' => ['documents' => [['url' => '/doc', 'accessStrategies' => [['type' => 'open']]]]]]],
            [Standard::HttpOpportunistic, ['origins' => ['http://example.org']]],
            [Standard::PrivacySandboxAttestations, $file + ['content' => self::ATTESTATION]],
            [Standard::Tpcd, $file + ['content' => '{"SubdomainOptOuts":[]}']],
            [Standard::RelatedWebsiteSet, $file + ['content' => '{"primary":"https://example.org"}']],
            [Standard::Mud, ['mediaType' => 'application/mud+json', 'content' => '{"example":true}']],
        ] as [$standard, $fields]) {
            foreach (ValidationProfile::cases() as $profile) {
                $rendered = $standard->render($standard->provide($fields), profile: $profile);
                $context = self::context(explode(';', $rendered->mediaType)[0]);
                $parser = new JsonDocumentParser($standard, $profile);
                self::assertSame(ParseOutcome::Parsed, $parser->parse($rendered->body, $context)->outcome, $standard->value);
                if (\in_array($standard, [Standard::HttpOpportunistic, Standard::Terraform], true)) {
                    continue;
                }

                $extended = preg_replace('/\{/', '{"extra":{"0":1e999},', $rendered->body, 1);
                self::assertIsString($extended);
                $result = $parser->parse($extended, $context);
                self::assertSame([], $result->diagnostics, $standard->value);
                $root = $result->value();
                self::assertNotNull($root);
                $object = $root->kind === JsonKind::Array ? $root->children()[0] : $root;
                self::assertSame('1e999', $object->member('extra')?->member('0')?->scalar());
            }
        }
    }

    public function testReferencesAreData(): void
    {
        $bytes = '[{"include":"https://example.invalid/list","unknown":{}},{"relation":["delegate_permission/common.handle_all_urls"],'
            . '"target":{"namespace":"web","site":"https://example.org"},"relation_extensions":{}}]';
        $result = (new JsonDocumentParser(Standard::AssetLinks))->parse($bytes, self::context());
        self::assertSame('https://example.invalid/list', $result->value()?->children()[0]->member('include')?->scalar());
        $apple = '{"applinks":{"apps":[],"details":[{"appID":"ABCDE12345.com.example","paths":["NOT /x","/*"],"future":1}]}}';
        $result = (new JsonDocumentParser(Standard::AppleAssociation))->parse($apple, self::context());
        self::assertSame('NOT /x', $result->value()?->member('applinks')?->member('details')?->children()[0]->member('paths')?->children()[0]->scalar());
    }

    public function testNodeInfo(): void
    {
        $parser = new JsonDocumentParser(Standard::NodeInfo);
        $future = '{"rel":"' . self::REL . '9.0","href":"https://example.org/future"}';
        foreach (['1.0', '1.1', '2.0', '2.1'] as $version) {
            $bytes = '{"links":[' . $future . ',{"rel":"' . self::REL . $version . '","href":"https://example.org/info"}]}';
            self::assertSame(ParseOutcome::Parsed, $parser->parse($bytes, self::context())->outcome);
            $protocols = $version[0] === '1' ? '{"inbound":["diaspora"],"outbound":["diaspora"]}' : '["activitypub"]';
            $data = '{"version":"' . $version . '","software":{"name":"diaspora","version":"4"},"protocols":' . $protocols
                . ',"services":{"inbound":[],"outbound":[]},"openRegistrations":false,"usage":{"users":{"total":0}},"metadata":{},"extra":null}';
            self::assertSame(ParseOutcome::Parsed, $parser->parse($data, self::context())->outcome);
            foreach (['Bad Name' => false, 'hubzilla' => $version !== '1.0', 'node-2' => $version[0] === '2'] as $name => $valid) {
                $changed = str_replace('"name":"diaspora"', '"name":"' . $name . '"', $data);
                self::assertSame($valid ? ParseOutcome::Parsed : ParseOutcome::Invalid, $parser->parse($changed, self::context())->outcome);
            }
            self::assertSame(ParseOutcome::Invalid, $parser->parse(str_replace($protocols, 'null', $data), self::context())->outcome);
        }
    }

    public function testSkillIdsAreUniqueWithinOneCard(): void
    {
        $base = '{"name":"Agent","description":"Example","version":"1","capabilities":{},'
            . '"supportedInterfaces":[{"url":"https://example.org","protocolBinding":"JSONRPC","protocolVersion":"1.0"}],'
            . '"defaultInputModes":["text/plain"],"defaultOutputModes":["text/plain"],"skills":[';
        $skill = '{"id":"one","name":"Example","description":"Example","tags":["test"]}';
        foreach (ValidationProfile::cases() as $profile) {
            $parser = new JsonDocumentParser(Standard::AgentCard, $profile);
            $duplicate = $base . $skill . ',' . $skill . ']}';
            self::assertSame(ParseOutcome::Invalid, $parser->parse($duplicate, self::context())->outcome);
            $distinct = $base . $skill . ',' . str_replace('one', 'One', $skill) . ']}';
            self::assertSame(ParseOutcome::Parsed, $parser->parse($distinct, self::context())->outcome);
        }
    }

    public function testOrdDocumentConstraints(): void
    {
        $template = '{"openResourceDiscoveryV1":{"documents":[{"url":"/doc","perspective":"system-type","accessStrategies":[{"type":"open"}]}]}}';
        foreach (ValidationProfile::cases() as $profile) {
            $parser = new JsonDocumentParser(Standard::OpenResourceDiscovery, $profile);
            foreach (['system-type', 'system-instance', 'system-version', 'system-independent'] as $perspective) {
                $bytes = str_replace('system-type', $perspective, $template);
                self::assertSame(ParseOutcome::Parsed, $parser->parse($bytes, self::context())->outcome);
            }
            $invalid = str_replace('system-type', 'bogus', $template);
            self::assertSame(ParseOutcome::Invalid, $parser->parse($invalid, self::context())->outcome);
            foreach ([
                '"bogus"' => false, '"basic-auth"' => true, '"example.org:read:v1"' => true,
                '"custom","customType":"invalid"' => false, '"custom","customType":"example.org:read:v01"' => true,
            ] as $replacement => $valid) {
                $bytes = str_replace('"open"', $replacement, $template);
                self::assertSame($valid ? ParseOutcome::Parsed : ParseOutcome::Invalid, $parser->parse($bytes, self::context())->outcome);
            }
        }
    }

    public function testUnsupportedVersions(): void
    {
        foreach ([
            [Standard::NodeInfo, '{"links":[{"rel":"' . self::REL . '3.0","href":"https://example.org/v3"}]}'],
            [Standard::NodeInfo, '{"version":"2.2"}'],
            [Standard::AgentCard, '{"supportedInterfaces":[{"protocolVersion":"9.0","url":"https://example.org","protocolBinding":"JSONRPC"}]}'],
            [Standard::OpenResourceDiscovery, '{"openResourceDiscoveryV2":{}}'],
            [Standard::PrivacySandboxAttestations, str_replace('version":1', 'version":3', self::ATTESTATION)],
        ] as [$standard, $bytes]) {
            $result = (new JsonDocumentParser($standard))->parse($bytes, self::context());
            self::assertSame(ParseOutcome::Unsupported, $result->outcome, $standard->value);
            self::assertSame(ParseCode::UnsupportedVersion, $result->diagnostics[0]->code);
            self::assertNull($result->value());
        }
    }

    public function testInvalidFields(): void
    {
        foreach ([
            [Standard::AssetLinks, '[{"include":"file:///x"}]'],
            [Standard::AssetLinks, '[{"relation":["a/b"],"target":{"namespace":"android_app","package_name":"a.b","sha256_cert_fingerprints":["AA"]}}]'],
            [Standard::AppleAssociation, '{"applinks":{"details":[{"appID":"example","paths":[1]}]}}'],
            [Standard::AppleAssociation, '{"applinks":{"details":[{"appIDs":["example"],"components":[{"exclude":1}]}]}}'],
            [Standard::AgentCard, '{"supportedInterfaces":{}}'],
            [Standard::ApiCatalog, '{"linkset":[{"item":[{"href":false}]}]}'],
            [Standard::NodeInfo, '{"links":[]}'],
            [Standard::MatrixClient, '{"m.homeserver":{"base_url":"https://example.org/?x"}}'],
            [Standard::MatrixServer, '{"m.server":"https://example.org"}'],
            [Standard::WebAuthn, '{"origins":[1]}'],
            [Standard::Nostr, '{"names":{"name":"invalid"}}'],
            [Standard::Gpc, '[]'],
            [Standard::TdmRep, '[{"location":"/","tdm-reservation":"1"}]'],
            [Standard::Microsoft, '{"associatedApplications":[{"applicationId":"x"}]}'],
            [Standard::TrafficAdvice, '[{"user_agent":"*","fraction":1.1}]'],
            [Standard::Terraform, '{"login.v1":{"client":"test","authz":"/a","token":"/t","ports":[2,1]}}'],
            [Standard::OpenResourceDiscovery, '{"openResourceDiscoveryV1":{"documents":[{"url":"/x","accessStrategies":[]}]}}'],
            [Standard::HttpOpportunistic, '["https://example.org"]'],
            [Standard::Mud, '[]'],
            [Standard::RelatedWebsiteSet, '{"primary":"https://example.org","associatedSites":["https://example.net"]}'],
            [Standard::Tpcd, '{"FirstPartyOptOutPercentage":37}'],
            [Standard::PrivacySandboxAttestations, '{"attestation_parser_version":1}'],
        ] as [$standard, $bytes]) {
            $result = (new JsonDocumentParser($standard))->parse($bytes, self::context());
            self::assertSame(ParseOutcome::Invalid, $result->outcome, $standard->value);
            self::assertNull($result->value());
        }
    }

    public function testExactFractionBoundaries(): void
    {
        $parser = new JsonDocumentParser(Standard::TrafficAdvice);
        foreach (['1.000000000000000001', '-1e-9999', '101e-2'] as $value) {
            $bytes = '[{"user_agent":"*","fraction":' . $value . '}]';
            self::assertSame(ParseOutcome::Invalid, $parser->parse($bytes, self::context())->outcome);
        }
        foreach (['-0', '1e-9999', '100e-2', '0.1e1'] as $value) {
            $bytes = '[{"user_agent":"*","fraction":' . $value . '}]';
            self::assertSame(ParseOutcome::Parsed, $parser->parse($bytes, self::context())->outcome);
        }
    }

    public function testProfilesAndLimits(): void
    {
        $bytes = '{"origins":["http://web:8080"]}';
        $parser = new JsonDocumentParser(Standard::WebAuthn);
        self::assertSame(ParseOutcome::Parsed, $parser->parse($bytes, self::context())->outcome);
        $local = new JsonDocumentParser(Standard::WebAuthn, ValidationProfile::Development);
        self::assertSame(ParseOutcome::Parsed, $local->parse($bytes, self::context())->outcome);
        $small = new ParseContext(new DateTimeImmutable('@0'), 'v1', 1, limits: new ParseLimits(maxBytes: 4));
        self::assertSame(ParseOutcome::LimitExceeded, $local->parse($bytes, $small)->outcome);
        self::assertSame(ParseOutcome::Unsupported, $local->parse($bytes, self::context('text/html'))->outcome);
        self::assertSame(ParseOutcome::Unsupported, (new JsonDocumentParser(Standard::Security))->parse('{}', self::context())->outcome);
        $matrix = new JsonDocumentParser(Standard::MatrixServer);
        self::assertSame(ParseOutcome::Parsed, $matrix->parse('{"m.server":"example.org"}', self::context('text/plain'))->outcome);
        $gpc = new JsonDocumentParser(Standard::Gpc);
        self::assertSame(ParseCode::DuplicateMember, $gpc->parse('{"gpc":true,"gpc":false}', self::context())->diagnostics[0]->code);
        $result = $gpc->parse("{\n\"gpc\":\"marker\",\n\"lastUpdate\":null}", self::context());
        self::assertSame([2, 3], array_column($result->diagnostics, 'line'));
        self::assertStringNotContainsString('marker', json_encode($result, \JSON_THROW_ON_ERROR));
    }

    private static function context(?string $type = null): ParseContext
    {
        return new ParseContext(new DateTimeImmutable('@0'), 'v1', 1, mediaType: $type);
    }
}
