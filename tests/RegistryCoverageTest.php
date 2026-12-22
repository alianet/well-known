<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Capability\HandlingKind;
use Alianet\WellKnown\Capability\RegistryCoverage;
use Alianet\WellKnown\Capability\ResourceCatalog;
use Alianet\WellKnown\Document\Configuration;
use Alianet\WellKnown\Document\Definitions;
use Alianet\WellKnown\Document\Fields;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Document\ValidationResult;
use Alianet\WellKnown\Registry\Registry;
use Alianet\WellKnown\Registry\Status;
use Alianet\WellKnown\StaticPublishing\PublicationPlan;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

final class RegistryCoverageTest extends TestCase
{
    private const HEADER = 'URI Suffix,Reference,Status,Change Controller,Related Information,Date Registered,Date Modified';

    public function testCoverageCountsRegistrationsOnceAndIgnoresUnregisteredPaths(): void
    {
        $registry = self::snapshot("matrix,,deprecated,,,,\n42,,permanent,,,,\njwks.json,,provisional,,,,\nmud,,obsoleted,,,,\n");
        $coverage = RegistryCoverage::forRegistry($registry);
        self::assertSame(4, $coverage->total);
        self::assertSame(1, $coverage->handled);
        self::assertSame(['42', 'jwks.json', 'mud'], $coverage->missing);
        $paths = ResourceCatalog::forRegistration('matrix');
        self::assertSame(['matrix/client', 'matrix/server'], array_column($paths, 'id'));
        foreach ($paths as $path) {
            self::assertSame(HandlingKind::Document, $path->handlingKind);
            self::assertTrue($path->isWithdrawn($registry));
        }

        self::assertSame([], ResourceCatalog::forRegistration('matrix/client'));
        self::assertSame(HandlingKind::Proof, ResourceCatalog::get('apple-developer-merchantid-domain-association')?->handlingKind);
        self::assertSame(HandlingKind::Route, ResourceCatalog::get('webfinger')?->handlingKind);
        self::assertNull(ResourceCatalog::get('apple-developer-domain-association.txt')?->handlingKind);
    }

    public function testRemovalKeepsLastKnownMetadataAndConfiguredDocument(): void
    {
        $row = 'gpc.json,ref,permanent,controller,details,2020-01-01,2021-01-01';
        $before = self::snapshot("other,,permanent,,,,\n$row\n");
        $after = self::snapshot("other,,permanent,,,,\n", "$row,2026-12-21\n");
        self::assertEquals($before->get('gpc.json'), $after->get('gpc.json'));
        self::assertSame(Status::Permanent, $after->get('gpc.json')?->status);
        self::assertSame('2026-12-21', $after->removedOn('gpc.json'));
        self::assertSame(1, RegistryCoverage::forRegistry($after)->total);
        self::assertSame(0, RegistryCoverage::forRegistry($after)->handled);
        $resource = ResourceCatalog::get('gpc.json');
        self::assertNotNull($resource);
        self::assertFalse($resource->isWithdrawn($before));
        self::assertTrue($resource->isWithdrawn($after));
        $config = Configuration::fromArray(['endpoints' => [
            $resource->id => ['enabled' => true, 'gpc' => true, 'lastUpdate' => '2025-01-01'],
        ]]);
        foreach (ValidationProfile::cases() as $profile) {
            $plan = PublicationPlan::fromConfiguration($config, 'https://example.test', profile: $profile);
            self::assertArrayHasKey('.well-known/gpc.json', $plan->files);
        }
    }

    public function testWithdrawalWarningsUseTheRegistrationAndNeverBlockValidation(): void
    {
        $registry = self::snapshot(
            "matrix,,deprecated,,,,\ngpc.json,,obsoleted,,,,\nsecurity.txt,,permanent,,,,\n",
            "nodeinfo,,permanent,,,,,2026-12-21\n",
        );
        foreach ([Standard::MatrixClient, Standard::MatrixServer, Standard::Gpc, Standard::NodeInfo] as $standard) {
            $fields = new Fields([], $standard->reference());
            Definitions::warnIfWithdrawn($standard, $fields, $registry);
            $result = new ValidationResult(...$fields->warnings);
            self::assertTrue($result->isValid());
            self::assertSame(['deprecated_registration'], array_column($result->issues, 'code'));
            self::assertSame($standard->reference(), $result->issues[0]->reference);
        }

        foreach ([Standard::Security, Standard::Jwks] as $standard) {
            $fields = new Fields([], $standard->reference());
            Definitions::warnIfWithdrawn($standard, $fields, $registry);
            self::assertSame([], $fields->warnings);
        }
    }

    public function testInvalidRemovalDateIsRejected(): void
    {
        $this->expectException(UnexpectedValueException::class);
        self::snapshot("a,,permanent,,,,\n", "b,,permanent,,,,,2026-02-29\n");
    }

    public function testRemovalDateWithNullByteUsesTheCsvErrorContract(): void
    {
        $this->expectException(UnexpectedValueException::class);
        self::snapshot("a,,permanent,,,,\n", "b,,permanent,,,,,2026-12-21\0\n");
    }

    public function testArchiveRequiresTheExtraColumnOnEveryRow(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('Unexpected IANA CSV row.');
        self::snapshot("a,,permanent,,,,\n", "b,,permanent,,,,,2026-12-21\nc,,permanent,,,,\n");
    }

    public function testArchiveCannotShadowLiveEntries(): void
    {
        $this->expectException(InvalidArgumentException::class);
        self::snapshot("a,,permanent,,,,\n", "a,,permanent,,,,,2026-12-21\n");
    }

    private static function snapshot(string $rows, string $removed = ''): Registry
    {
        $current = fopen('php://temp', 'w+b');
        $archive = fopen('php://temp', 'w+b');
        self::assertIsResource($current);
        self::assertIsResource($archive);
        fwrite($current, self::HEADER . "\n" . $rows);
        fwrite($archive, self::HEADER . ",Removed On\n" . $removed);
        rewind($current);
        rewind($archive);

        return Registry::fromSnapshots($current, $archive);
    }
}
