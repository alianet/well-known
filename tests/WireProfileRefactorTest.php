<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\AssetLinks;
use Alianet\WellKnown\Document\Nostr;
use Alianet\WellKnown\Document\ServiceReference;
use Alianet\WellKnown\Document\Terraform;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Wire\TextSyntax;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use SensitiveParameter;

final class WireProfileRefactorTest extends TestCase
{
    public function testReferencePolicyBoundaries(): void
    {
        foreach (ValidationProfile::cases() as $profile) {
            foreach ([
                './api' => true,
                '//example.org/api' => true,
                'https://example.org/api?q=1' => true,
                'http://localhost:8080/api' => $profile !== ValidationProfile::Strict,
                'https://example.org/api#fragment' => false,
                'https://user:pass@example.org/api' => false,
                'https://example.org/?token=secret' => false,
                'https://example.org/%50RIVATE%20KEY-----' => false,
                'ftp://example.org/api' => false,
            ] as $reference => $expected) {
                self::assertSame($expected, ServiceReference::validReference($reference, $profile));
                self::assertSame($expected, Terraform::validReference($reference, $profile));
            }
        }
    }

    public function testConsolidatedPatternsPreserveByteBoundaries(): void
    {
        // Freeze both former consumer patterns and compare the shared publication policy.
        foreach (range(0, 255) as $byte) {
            foreach (['com.' . \chr($byte), 'com.a' . \chr($byte), \chr($byte) . '.app'] as $package) {
                self::assertSame(preg_match('/^[a-z]\w*(?:\.[a-z]\w*)+$/iD', $package), preg_match(AssetLinks::ANDROID_PACKAGE, $package));
            }
            $fingerprint = str_repeat('ab:', 31) . 'a' . \chr($byte);
            self::assertSame(preg_match('/^(?:[a-f0-9]{2}:){31}[a-f0-9]{2}$/iD', $fingerprint), preg_match(AssetLinks::SHA256_FINGERPRINT, $fingerprint));
            $key = str_repeat('a', 63) . \chr($byte);
            self::assertSame(preg_match('/^[a-f0-9]{64}$/D', $key), preg_match(Nostr::PUBLIC_KEY, $key));
            self::assertSame(preg_match('/^[a-z0-9_.-]+$/D', $key), preg_match(Nostr::LOCAL_PART, $key));
        }
    }

    public function testSharedPublisherPoliciesPreserveStaticHttpParity(): void
    {
        $fixtures = \Alianet\WellKnown\Tests\Fixtures\DocumentFixtures::valid() + [
            'nostr.json' => ['names' => ['alice' => str_repeat('a', 64)]],
            'terraform.json' => ['services' => ['modules.v1' => './api']],
        ];
        foreach (ValidationProfile::cases() as $profile) {
            $origin = $profile === ValidationProfile::Strict ? 'https://example.org' : 'http://localhost:8080';
            foreach ([\Alianet\WellKnown\Document\Standard::AssetLinks, \Alianet\WellKnown\Document\Standard::Nostr, \Alianet\WellKnown\Document\Standard::Terraform] as $standard) {
                $config = \Alianet\WellKnown\Document\Configuration::fromArray([
                    'endpoints' => [$standard->value => ['enabled' => true] + $fixtures[$standard->value]],
                ]);
                $plan = \Alianet\WellKnown\StaticPublishing\PublicationPlan::fromConfiguration($config, $origin, profile: $profile);
                $endpoint = \Alianet\WellKnown\Http\Endpoint::discovery($config->documents[$standard->value], $origin, $profile);
                $response = (new \Alianet\WellKnown\Http\EndpointResolver([$origin => [$endpoint]]))->resolve(
                    new \Alianet\WellKnown\Http\EndpointContext($origin, 'GET', $standard->path()),
                );
                self::assertNotNull($response);
                self::assertSame(200, $response->statusCode);
                self::assertSame($plan->files[substr($standard->path(), 1)]->body, $response->body);
            }
        }
    }

    public function testTextSyntaxRawParametersAreSensitive(): void
    {
        foreach ((new ReflectionClass(TextSyntax::class))->getMethods() as $method) {
            foreach ($method->getParameters() as $parameter) {
                if (!\in_array($parameter->getName(), ['name', 'value', 'line', 'host'], true)) {
                    continue;
                }
                self::assertCount(1, $parameter->getAttributes(SensitiveParameter::class));
            }
        }
    }
}
