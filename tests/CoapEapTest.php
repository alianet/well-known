<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Capability\HandlingKind;
use Alianet\WellKnown\Capability\ResourceCatalog;
use Alianet\WellKnown\Document\Configuration;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\CoapEap;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResolver;
use Alianet\WellKnown\Http\Origin;
use Alianet\WellKnown\Http\ServiceDefinition;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class CoapEapTest extends TestCase
{
    public function testExternalTrigger(): void
    {
        $resource = ResourceCatalog::forRegistration('coap-eap')[0];
        self::assertSame(HandlingKind::ExternalService, $resource->handlingKind);
        $path = CoapEap::path();
        self::assertSame([], $path->match($resource->basePath));
        foreach (['/', '/device', '%00', "/\n", '/..', str_repeat('x', 8192)] as $extra) {
            self::assertNull($path->match($resource->basePath . $extra));
        }
        $resolver = new EndpointResolver(['https://example.org' => []]);
        foreach (['GET', 'HEAD', 'POST'] as $method) {
            foreach (['https://example.org', 'https://other.example'] as $host) {
                self::assertNull($resolver->resolve(new EndpointContext($host, $method, $resource->basePath)));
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
                Configuration::fromArray(['endpoints' => ['coap-eap' => $settings]]);
                self::fail('Accepted managed CoAP-EAP.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame(CoapEap::NOTICE, $exception->getMessage());
            }
        }
    }

    public function testHttpProviderCannotClaimTrigger(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(CoapEap::NOTICE);
        new ServiceDefinition(CoapEap::path(), ['POST'], [204], []);
    }
}
