<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Capability\HandlingKind;
use Alianet\WellKnown\Capability\ResourceCatalog;
use Alianet\WellKnown\Document\Configuration;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResolver;
use Alianet\WellKnown\Http\Origin;
use Alianet\WellKnown\Http\Rd;
use Alianet\WellKnown\Http\ServiceDefinition;
use Alianet\WellKnown\Http\ServicePath;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class RdTest extends TestCase
{
    public function testExactExternalPath(): void
    {
        $resource = ResourceCatalog::forRegistration('rd')[0];
        self::assertSame(HandlingKind::ExternalService, $resource->handlingKind);
        $path = Rd::path();
        $base = '/.well-known/rd';
        self::assertSame($base . "{?ep,d,lt,extra-attrs*}", Rd::URI_TEMPLATE);
        self::assertSame($resource->basePath, $path->template);
        self::assertSame([], $path->match($base));
        foreach (['/', '/other', '%00', '%2F', "\n", '/..', str_repeat('x', 8192)] as $extra) {
            self::assertNull($path->match($base . $extra));
        }
        $resolver = new EndpointResolver(['https://example.org' => []]);
        foreach (['GET', 'HEAD', 'POST', 'PUT', 'DELETE'] as $method) {
            foreach (['https://example.org', 'https://other.example'] as $host) {
                self::assertNull($resolver->resolve(new EndpointContext($host, $method, $base)));
            }
        }
        foreach (ValidationProfile::cases() as $profile) {
            foreach (['http://localhost:80', 'https://[::1]:443', 'https://example.org'] as $url) {
                self::assertNull($resource->publicationOriginIssue(Origin::fromString($url), $profile));
            }
        }
    }

    public function testDocumentAndRouteSettingsAreRejectedWithoutEchoingInput(): void
    {
        foreach (['static', 'dynamic', 'redirect'] as $mode) {
            try {
                $settings = ['enabled' => true, 'mode' => $mode, 'body' => "PRIVATE KEY\n" . str_repeat('x', 8192)];
                Configuration::fromArray(['endpoints' => ['rd' => $settings]]);
                self::fail('Accepted managed RD.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame(Rd::NOTICE, $exception->getMessage());
            }
        }
    }

    public function testHttpProviderCannotClaimAnyRdPath(): void
    {
        foreach ([Rd::path(), new ServicePath('rd', ['child'])] as $path) {
            try {
                new ServiceDefinition($path, ['POST'], [204], []);
                self::fail('Accepted an HTTP route for RD.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame(Rd::NOTICE, $exception->getMessage());
            }
        }
    }
}
