<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Capability\HandlingKind;
use Alianet\WellKnown\Capability\ResourceCatalog;
use Alianet\WellKnown\Document\Configuration;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResolver;
use Alianet\WellKnown\Http\Masque;
use Alianet\WellKnown\Http\Origin;
use Alianet\WellKnown\Http\ServiceDefinition;
use Alianet\WellKnown\Http\ServicePath;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class MasqueTest extends TestCase
{
    public function testExternalOperationPrefixes(): void
    {
        $resource = ResourceCatalog::forRegistration('masque')[0];
        self::assertSame(HandlingKind::ExternalService, $resource->handlingKind);
        [$udp, $ip] = Masque::paths();
        $base = Masque::BASE;
        self::assertSame(Masque::UDP, $udp->template);
        self::assertSame(Masque::IP, $ip->template);
        foreach (['1', '443', '65535'] as $port) {
            self::assertSame(['target_host' => '2001:db8::1', 'target_port' => $port], $udp->match($base . '/udp/2001%3Adb8%3A%3A1/' . $port . '/'));
        }
        foreach (['0', '65536', '', '1%00'] as $port) {
            self::assertNull($udp->match($base . '/udp/example.org/' . $port . '/'));
        }
        self::assertSame(['target' => '*', 'ipproto' => '*'], $ip->match($base . '/ip/%2A/%2A/'));
        foreach (['0', '255'] as $number) {
            self::assertSame(['target' => '192.0.2.0/24', 'ipproto' => $number], $ip->match($base . '/ip/192.0.2.0%2F24/' . $number . '/'));
        }
        foreach (['*/*/', '%2A/256/', '%2A/1', "a\n/1/", '../1/', '%00/1/', str_repeat('x', 254) . '/1/'] as $invalid) {
            self::assertNull($ip->match($base . '/ip/' . $invalid));
        }
        $resolver = new EndpointResolver(['https://example.org' => []]);
        foreach (['GET', 'HEAD', 'POST', 'CONNECT'] as $method) {
            foreach (['https://example.org', 'https://other.example'] as $host) {
                foreach (['', '/ip/%2A/%2A/', '/udp/localhost/80/'] as $suffix) {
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
                Configuration::fromArray(['endpoints' => ['masque' => $settings]]);
                self::fail('Accepted managed MASQUE.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame(Masque::NOTICE, $exception->getMessage());
            }
        }
    }

    public function testHttpProviderCannotClaimAnyMasquePath(): void
    {
        foreach ([new ServicePath('masque'), ...Masque::paths()] as $path) {
            try {
                new ServiceDefinition($path, ['PUT'], [204], []);
                self::fail('Accepted an HTTP route for MASQUE.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame(Masque::NOTICE, $exception->getMessage());
            }
        }
    }
}
