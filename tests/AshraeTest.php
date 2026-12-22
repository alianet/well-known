<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Capability\HandlingKind;
use Alianet\WellKnown\Capability\ResourceCatalog;
use Alianet\WellKnown\Document\Severity;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Ashrae;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResolver;
use Alianet\WellKnown\Http\Origin;
use PHPUnit\Framework\TestCase;

final class AshraeTest extends TestCase
{
    public function testExternalDiscovery(): void
    {
        $resource = ResourceCatalog::forRegistration('ashrae')[0];
        self::assertSame(HandlingKind::ExternalService, $resource->handlingKind);
        $path = Ashrae::path();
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
            foreach (['http://127.0.0.1:443', 'https://backend:80', 'http://[::1]:65535'] as $url) {
                self::assertSame(
                    $profile === ValidationProfile::Strict ? Severity::Error : Severity::Warning,
                    $resource->publicationOriginIssue(Origin::fromString($url), $profile)?->severity,
                );
            }
        }
    }
}
