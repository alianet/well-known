<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Capability\HandlingKind;
use Alianet\WellKnown\Capability\ResourceCatalog;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Coap;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResolver;
use Alianet\WellKnown\Http\Origin;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class CoapTest extends TestCase
{
    public function testExternalHandshake(): void
    {
        $resource = ResourceCatalog::forRegistration('coap')[0];
        self::assertSame(HandlingKind::ExternalService, $resource->handlingKind);
        $path = Coap::path();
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
            $origin = Origin::fromString('http://localhost:8000');
            self::assertNull($resource->publicationOriginIssue($origin, $profile));
            self::assertSame('http://[::1]:65535', Coap::upstream($origin, 'http://[::1]:65535')->canonical());
        }
    }

    public function testInvalidUpstreamIsNeverEchoed(): void
    {
        $origin = Origin::fromString('https://example.org');
        foreach (['https://EXAMPLE.org:443', "http://host\n", 'http://host:65536', [], str_repeat('a', 8192), 'PRIVATE KEY'] as $value) {
            try {
                Coap::upstream($origin, $value);
                self::fail('Accepted invalid WebSocket upstream.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('Use a separate HTTP or HTTPS origin for the CoAP WebSocket handshake.', $exception->getMessage());
            }
        }
    }
}
