<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\Configuration;
use Alianet\WellKnown\Document\InvalidDocument;
use Alianet\WellKnown\StaticPublishing\PublicationPlan;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class PublicationPlanTest extends TestCase
{
    public function testPlanHasDeterministicPathsBytesAndMediaTypes(): void
    {
        $settings = [
            'security.txt' => [
                'enabled' => true,
                'contact' => ['mailto:security@example.test'],
                'expires' => '2027-02-01T00:00:00Z',
                'canonical' => ['https://example.test/.well-known/security.txt'],
            ],
            'gpc.json' => ['enabled' => true, 'gpc' => true, 'lastUpdate' => '2026-01-01'],
            'assetlinks.json' => ['enabled' => false],
        ];
        $now = new DateTimeImmutable('2026-11-30T00:00:00Z');
        $first = PublicationPlan::fromConfiguration(
            Configuration::fromArray(['endpoints' => $settings]),
            'https://example.test',
            $now,
        );
        $second = PublicationPlan::fromConfiguration(
            Configuration::fromArray(['endpoints' => array_reverse($settings, preserve_keys: true)]),
            'https://example.test',
            $now,
        );
        self::assertEquals($first, $second);
        self::assertSame(['.well-known/gpc.json', '.well-known/security.txt'], array_keys($first->files));
        self::assertSame('application/json', $first->files['.well-known/gpc.json']->mediaType);
        self::assertSame('text/plain; charset=utf-8', $first->files['.well-known/security.txt']->mediaType);
    }

    public function testInvalidDocumentPreventsPlanning(): void
    {
        $this->expectException(InvalidDocument::class);
        PublicationPlan::fromConfiguration(
            Configuration::fromArray(['endpoints' => ['gpc.json' => ['enabled' => true]]]),
            'https://example.test',
        );
    }

    public function testRejectsOriginWithPath(): void
    {
        $this->expectException(InvalidArgumentException::class);
        PublicationPlan::fromConfiguration(Configuration::fromArray([]), 'https://example.test/other');
    }

    public function testSecurityCanonicalMustIncludePublicationUri(): void
    {
        $config = Configuration::fromArray([
            'endpoints' => [
                'security.txt' => [
                    'enabled' => true,
                    'contact' => ['mailto:security@example.test'],
                    'expires' => '2027-02-01T00:00:00Z',
                    'canonical' => ['https://other.example.test/.well-known/security.txt'],
                ],
            ],
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Canonical field must include its public URI.');
        PublicationPlan::fromConfiguration(
            $config,
            'https://example.test',
            new DateTimeImmutable('2026-11-30T00:00:00Z'),
        );
    }

    public function testMtaStsRequiresPolicyOrigin(): void
    {
        $config = Configuration::fromArray([
            'endpoints' => ['mta-sts.txt' => ['enabled' => true, 'policy_mode' => 'none', 'max_age' => 0]],
        ]);
        $plan = PublicationPlan::fromConfiguration($config, 'https://mta-sts.example.com');
        self::assertSame('text/plain; charset=us-ascii', $plan->files['.well-known/mta-sts.txt']->mediaType);

        $this->expectException(InvalidArgumentException::class);
        PublicationPlan::fromConfiguration($config, 'https://example.test');
    }
}
