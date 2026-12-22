<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Configuration\AuthoringSchema;
use Alianet\WellKnown\Configuration\InvalidRouteConfiguration;
use Alianet\WellKnown\Document\Configuration;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Endpoint;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResolver;
use Alianet\WellKnown\Publication\AssessmentStatus;
use Alianet\WellKnown\Tests\Fixtures\DocumentFixtures;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class RouteConfigurationTest extends TestCase
{
    private const array IDS = ['caldav', 'carddav', 'change-password'];
    private const array ACTIVE = ['enabled' => true, 'mode' => 'redirect'];

    public function testRedirectsAreOptInAndSeparateFromDocuments(): void
    {
        self::assertSame([], Configuration::fromArray([])->routes);
        foreach ([[], ['enabled' => false], ['mode' => 'redirect', 'location' => '/dav']] as $settings) {
            $config = Configuration::fromArray(['endpoints' => array_fill_keys(self::IDS, $settings)]);
            self::assertSame([], $config->routes);
            self::assertSame([], $config->documents);
        }

        $settings = [];
        foreach (DocumentFixtures::valid() as $id => $fields) {
            $settings[$id] = ['enabled' => true] + $fields;
        }

        $documents = Configuration::fromArray(['endpoints' => $settings])->documents;
        $settings += array_fill_keys(array_reverse(self::IDS), self::ACTIVE + ['location' => '/service']);
        $mixed = Configuration::fromArray(['endpoints' => $settings]);
        self::assertSame(self::IDS, array_keys($mixed->routes));
        self::assertEquals($documents, $mixed->documents);
        foreach ($mixed->documents as $id => $document) {
            $rendered = Standard::from($id)->render($document, new DateTimeImmutable('2026-11-30T00:00:00Z'));
            self::assertStringEqualsFile(__DIR__ . '/Fixtures/documents/' . $id . '.expected', $rendered->body);
        }
    }

    public function testAssessmentAndHttpUseCorePolicies(): void
    {
        foreach (self::IDS as $id) {
            $settings = self::ACTIVE + ['location' => 'https://service.example/' . $id];
            $entry = Configuration::fromArray(['endpoints' => [$id => $settings]])->routes[$id];
            self::assertSame($id, $entry->route->value);
            self::assertSame($settings['location'], $entry->location);
            self::assertSame(AssessmentStatus::Invalid, $entry->assess('bad origin')->publication);
            self::assertSame(AssessmentStatus::Invalid, $entry->assess('http://localhost:8085')->publication);
            foreach (ValidationProfile::cases() as $profile) {
                $origin = $profile === ValidationProfile::Strict ? 'https://example.org' : 'http://localhost:8085';
                $assessment = $entry->assess($origin, $profile);
                self::assertSame(AssessmentStatus::Accepted, $assessment->publication);
                $path = '/.well-known/' . $id;
                self::assertSame($path, $assessment->path);
                $endpoint = Endpoint::redirect($entry->route, $entry->location, $profile);
                self::assertEquals($endpoint->policy, $entry->policy);
                $resolver = new EndpointResolver([$origin => [$endpoint]]);
                foreach ($entry->policy->methods as $method) {
                    $result = $resolver->resolve(new EndpointContext($origin, $method, $path));
                    self::assertSame($entry->policy->successStatus, $result?->statusCode);
                    self::assertSame([$entry->location], $result->headers['Location']);
                }

                self::assertSame(405, $resolver->resolve(new EndpointContext($origin, 'POST', $path))?->statusCode);
                self::assertNull($resolver->resolve(new EndpointContext('https://other.example', 'GET', $path)));
            }
        }
    }

    public function testApplicationServiceRequiredEvenWhenDisabled(): void
    {
        foreach ([true, false] as $enabled) {
            try {
                Configuration::fromArray(['endpoints' => ['webfinger' => ['enabled' => $enabled]]]);
                self::fail('WebFinger needs a provider.');
            } catch (InvalidRouteConfiguration $error) {
                self::assertSame('application_service_required', $error->issue->code);
                self::assertSame('endpoints.webfinger', $error->issue->path);
            }
        }
    }

    public function testRejectsMalformedSettingsAndUnsafeLocationsWithoutEchoingInput(): void
    {
        $limit = '/' . str_repeat('a', 2047);
        $valid = self::ACTIVE + ['location' => $limit];
        self::assertSame($limit, Configuration::fromArray(['endpoints' => ['caldav' => $valid]])->routes['caldav']->location);
        $invalid = [
            null, ['enabled' => null], ['enabled' => 1], ['mode' => null], ['mode' => 'static'],
            ['enabled' => true, 'location' => '/dav'], self::ACTIVE, $valid + ['extra' => true],
        ];
        foreach ([null, [], '', '//evil.example', '/a%0d', "/a\n", '/.well-known/caldav', $limit . 'b',
            'https://private@example.net', '-----BEGIN PRIVATE KEY-----'] as $location) {
            $invalid[] = self::ACTIVE + ['location' => $location];
        }

        foreach ($invalid as $settings) {
            try {
                Configuration::fromArray(['endpoints' => ['caldav' => $settings]]);
                self::fail('Invalid route accepted.');
            } catch (InvalidRouteConfiguration $error) {
                self::assertStringStartsWith('endpoints.caldav', $error->issue->path);
                self::assertStringNotContainsString('private', strtolower($error->getMessage()));
            }
        }
    }

    public function testMixedSchemaPreservesDocumentDefinitions(): void
    {
        $schema = AuthoringSchema::load();
        /** @var array{properties: array{endpoints: array{properties: object}}} $static */
        $static = $schema->staticConfiguration(Standard::cases());
        /** @var array{properties: array{endpoints: array{properties: object}}} $mixed */
        $mixed = $schema->configuration(Standard::cases());
        /** @var array<string, array<string, mixed>> $resources */
        $resources = $schema->catalog()['resources'];
        $entries = (array) $mixed['properties']['endpoints']['properties'];
        foreach (self::IDS as $id) {
            self::assertSame($entries[$id], $resources[$id]['routeSettings']);
            self::assertIsArray($entries[$id]);
            self::assertSame(['required' => ['mode', 'location']], $entries[$id]['then']);
            $properties = $entries[$id]['properties'];
            self::assertIsArray($properties);
            self::assertSame(['type' => 'boolean', 'default' => false], $properties['enabled']);
            self::assertSame(['const' => 'redirect'], $properties['mode']);
            unset($entries[$id]);
        }

        self::assertArrayNotHasKey('webfinger', $entries);
        self::assertSame((array) $static['properties']['endpoints']['properties'], $entries);
    }
}
