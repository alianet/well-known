<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Capability\HandlingKind;
use Alianet\WellKnown\Capability\ResourceCatalog;
use Alianet\WellKnown\Document\Configuration;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Dots;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResolver;
use Alianet\WellKnown\Http\Origin;
use Alianet\WellKnown\Http\ServiceDefinition;
use Alianet\WellKnown\Http\ServicePath;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class DotsTest extends TestCase
{
    public function testExternalOperationPrefixes(): void
    {
        $resource = ResourceCatalog::forRegistration('dots')[0];
        self::assertSame(HandlingKind::ExternalService, $resource->handlingKind);
        $path = Dots::path();
        $base = '/.well-known/dots';
        self::assertSame($resource->basePath, $path->template);
        foreach (['mitigate', 'config', 'hb'] as $operation) {
            self::assertSame(['operation' => $operation], $path->match($base . '/' . $operation));
        }
        foreach (['', '/', '/HB', '/other', '/hb%00', '/hb%2Fconfig', "/\n", '/..', str_repeat('x', 8192)] as $extra) {
            self::assertNull($path->match($base . $extra));
        }
        $resolver = new EndpointResolver(['https://example.org' => []]);
        foreach (['GET', 'HEAD', 'POST', 'PUT', 'DELETE'] as $method) {
            foreach (['https://example.org', 'https://other.example'] as $host) {
                foreach (['', '/config', '/hb', '/mitigate/cuid=x/mid=1'] as $suffix) {
                    self::assertNull($resolver->resolve(new EndpointContext($host, $method, $base . $suffix)));
                }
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
                Configuration::fromArray(['endpoints' => ['dots' => $settings]]);
                self::fail('Accepted managed DOTS.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame(Dots::NOTICE, $exception->getMessage());
            }
        }
    }

    public function testHttpProviderCannotClaimAnyDotsPath(): void
    {
        foreach ([new ServicePath('dots'), Dots::path(), new ServicePath('dots', ['hb'])] as $path) {
            try {
                new ServiceDefinition($path, ['PUT'], [204], []);
                self::fail('Accepted an HTTP route for DOTS.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame(Dots::NOTICE, $exception->getMessage());
            }
        }
    }
}
