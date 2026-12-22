<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Capability\HandlingKind;
use Alianet\WellKnown\Capability\ResourceCatalog;
use Alianet\WellKnown\Document\Configuration;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResolver;
use Alianet\WellKnown\Http\Mercure;
use Alianet\WellKnown\Http\Origin;
use Alianet\WellKnown\Http\ServiceDefinition;
use Alianet\WellKnown\Http\ServicePath;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class MercureTest extends TestCase
{
    public function testExternalHub(): void
    {
        $resource = ResourceCatalog::forRegistration('mercure')[0];
        self::assertSame(HandlingKind::ExternalService, $resource->handlingKind);
        [$path] = Mercure::paths();
        $base = '/.well-known/mercure';
        self::assertSame($base, $path->template);
        self::assertSame([], $path->match($base));
        foreach (['/', '/subscriptions', '?match=x', "\n", str_repeat('x', 8192)] as $suffix) {
            self::assertNull($path->match($base . $suffix));
        }
        $resolver = new EndpointResolver(['https://example.org' => []]);
        foreach (['GET', 'HEAD', 'POST', 'OPTIONS', 'QUERY', 'DELETE'] as $method) {
            foreach (['https://example.org', 'https://other.example'] as $host) {
                foreach (['', '/subscriptions'] as $suffix) {
                    self::assertNull($resolver->resolve(new EndpointContext($host, $method, $base . $suffix)));
                }
            }
        }
        foreach (ValidationProfile::cases() as $profile) {
            $issue = $resource->publicationOriginIssue(Origin::fromString('http://localhost:8080'), $profile);
            self::assertSame($profile === ValidationProfile::Strict ? 'error' : 'warning', $issue?->severity->value);
            foreach (['https://[::1]:443', 'https://example.org'] as $url) {
                self::assertNull($resource->publicationOriginIssue(Origin::fromString($url), $profile));
            }
        }
    }

    public function testDocumentAndRouteSettingsAreRejectedWithoutEchoingInput(): void
    {
        foreach (['static', 'dynamic', 'redirect'] as $mode) {
            try {
                $settings = ['enabled' => true, 'mode' => $mode, 'body' => "PRIVATE KEY\n" . str_repeat('x', 8192)];
                Configuration::fromArray(['endpoints' => ['mercure' => $settings]]);
                self::fail('Accepted managed Mercure.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame(Mercure::NOTICE, $exception->getMessage());
            }
        }
    }

    public function testHttpProviderCannotClaimAnyMercurePath(): void
    {
        foreach ([new ServicePath('mercure', ['subscriptions']), ...Mercure::paths()] as $path) {
            try {
                new ServiceDefinition($path, ['PUT'], [204], []);
                self::fail('Accepted an HTTP route for Mercure.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame(Mercure::NOTICE, $exception->getMessage());
            }
        }
    }
}
