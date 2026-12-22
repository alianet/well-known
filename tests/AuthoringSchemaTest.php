<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Capability\PublicationMode;
use Alianet\WellKnown\Capability\ResourceCatalog;
use Alianet\WellKnown\Configuration\AuthoringSchema;
use Alianet\WellKnown\Document\Configuration;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Endpoint;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResolver;
use Alianet\WellKnown\Publication\AssessmentStatus;
use Alianet\WellKnown\Publication\PublicationAssessor;
use Alianet\WellKnown\StaticPublishing\PublicationPlan;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class AuthoringSchemaTest extends TestCase
{
    public function testCoverageAndDeterminism(): void
    {
        $catalog = AuthoringSchema::load()->catalog();
        self::assertSame($catalog, AuthoringSchema::load()->catalog());
        $resources = $catalog['resources'];
        self::assertIsArray($resources);
        self::assertSame(array_column(ResourceCatalog::all(), 'id'), array_keys($resources));
        foreach (ResourceCatalog::all() as $resource) {
            $entry = $resources[$resource->id];
            self::assertIsArray($entry);
            self::assertSame(array_column($resource->publicationModes(), 'value'), $entry['modes']);
            self::assertSame($resource->standard !== null, \is_array($entry['fields']));
        }

        self::assertSame([], Configuration::fromArray([
            'endpoints' => ['security.txt' => AuthoringSchema::disabledEndpoint()],
        ])->documents);
    }

    public function testPublishedExamplesPassCoreDocumentValidation(): void
    {
        $schema = AuthoringSchema::load();
        $count = 0;
        foreach (Standard::cases() as $standard) {
            $examples = $schema->fields($standard)['examples'] ?? [];
            self::assertIsArray($examples);
            foreach ($examples as $example) {
                self::assertIsArray($example);
                foreach (ValidationProfile::cases() as $profile) {
                    self::assertTrue($standard->validate($standard->provide($example), profile: $profile)->isValid());
                }
                $count++;
            }
        }

        self::assertGreaterThan(0, $count);
    }

    public function testDisabledGuideExamplesPassFieldValidationAndPublishIdenticalBytes(): void
    {
        $now = new DateTimeImmutable('2026-12-02T00:00:00Z');
        foreach (Standard::cases() as $standard) {
            $guide = match ($standard) {
                Standard::Tpcd => 'tpcd',
                Standard::TorRelayRsa, Standard::TorRelayEd25519 => 'tor-relay',
                default => str_replace('/', '-', $standard->value),
            };
            $markdown = file_get_contents(__DIR__ . "/../docs/standards/$guide.md");
            self::assertIsString($markdown);
            // Exercise both checkout styles on every host without changing payload fixtures.
            $markdown = str_replace("\r\n", "\n", $markdown);
            $markdown = str_replace("\n", "\r\n", $markdown);
            preg_match('/^```json\r?\n(.*?)^```\r?$/ms', $markdown, $matches);
            $json = $matches[1] ?? self::fail('Missing JSON example in ' . $guide);
            /** @var array{endpoints: array<string, array<string, mixed>>} $config */
            $config = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
            self::assertFalse($config['endpoints'][$standard->value]['enabled'], $guide);
            self::assertSame([], Configuration::fromArray($config)->documents, $guide);
            if ($standard === Standard::DntPolicy) {
                $config['endpoints'][$standard->value]['content'] = file_get_contents(__DIR__ . '/Fixtures/dnt-policy-1.0.txt');
            }
            $config['endpoints'][$standard->value]['enabled'] = true;
            $configuration = Configuration::fromArray($config);
            $document = $configuration->documents[$standard->value];
            $validation = $standard->validate($document, $now);
            self::assertTrue($validation->isValid(), $guide . ': ' . ($validation->issues[0]->message ?? ''));
            $origin = match ($standard) {
                Standard::HttpOpportunistic => 'http://example.com',
                Standard::MtaSts => 'https://mta-sts.example.com',
                Standard::DidWeb => 'https://id.example.com',
                Standard::OAuthServer, Standard::OpenId => 'https://auth.example.com',
                Standard::OAuthResource => 'https://api.example.com',
                default => 'https://example.com',
            };
            foreach (ValidationProfile::cases() as $profile) {
                $plan = PublicationPlan::fromConfiguration($configuration, $origin, $now, $profile);
                $file = $plan->files[substr($standard->path(), 1)];
                $endpoint = Endpoint::discovery($document, $origin, $profile, $now);
                $resolver = new EndpointResolver([$origin => [$endpoint]]);
                $get = $resolver->resolve(new EndpointContext($origin, 'GET', $standard->path()), $now);
                self::assertNotNull($get, $guide);
                self::assertSame(200, $get->statusCode, $guide);
                self::assertSame($file->body, $get->body, $guide);
                self::assertSame([$file->mediaType], $get->headers['Content-Type'], $guide);
                $head = $resolver->resolve(new EndpointContext($origin, 'HEAD', $standard->path()), $now);
                self::assertNotNull($head, $guide);
                self::assertSame(200, $head->statusCode, $guide);
                self::assertSame('', $head->body, $guide);
                self::assertSame(405, $resolver->resolve(new EndpointContext($origin, 'POST', $standard->path()))?->statusCode);
                self::assertNull($resolver->resolve(new EndpointContext('https://other.example.net', 'GET', $standard->path())));
            }
        }
    }

    public function testStructuralAndSemanticValidationAreIndependent(): void
    {
        $origin = 'http://localhost:8080';
        $id = Standard::OAuthResource->value;
        $configuration = Configuration::fromArray([
            'endpoints' => [$id => ['enabled' => true, 'resource' => "$origin/private"]],
        ]);
        $document = $configuration->documents[$id];
        $strict = PublicationAssessor::document($document, $origin, PublicationMode::Dynamic);
        $preview = PublicationAssessor::document($document, $origin, PublicationMode::Dynamic, ValidationProfile::Development);
        self::assertSame(AssessmentStatus::Invalid, $strict->document);
        self::assertSame(AssessmentStatus::Accepted, $preview->publication);
        $static = PublicationAssessor::document($document, $origin, PublicationMode::Static, ValidationProfile::Development);
        self::assertSame(AssessmentStatus::Unsupported, $static->publication);
    }

    public function testNestedUnknownFieldsAndConditionalFieldsRemainValidatedByCore(): void
    {
        $standard = Standard::AssetLinks;
        $target = ['namespace' => 'web', 'site' => 'https://example.net'];
        $statement = ['relation' => ['delegate_permission/common.handle_all_urls'], 'target' => $target];
        self::assertTrue($standard->validate($standard->provide(['statements' => [$statement]]))->isValid());
        $statement['target']['unknown'] = true;
        self::assertSame('unknown_field', $standard->validate($standard->provide(['statements' => [$statement]]))->issues[0]->code);

        $mta = Standard::MtaSts;
        self::assertTrue($mta->validate($mta->provide(['policy_mode' => 'none', 'max_age' => 0]))->isValid());
        self::assertFalse($mta->validate($mta->provide(['policy_mode' => 'enforce', 'max_age' => 0]))->isValid());
    }
}
