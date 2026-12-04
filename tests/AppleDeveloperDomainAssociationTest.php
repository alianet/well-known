<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\Configuration;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResolver;
use Alianet\WellKnown\Registry\Category;
use Alianet\WellKnown\Registry\Entry;
use Alianet\WellKnown\Registry\Registry;
use Alianet\WellKnown\StaticPublishing\PublicationPlan;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class AppleDeveloperDomainAssociationTest extends TestCase
{
    private const ID = 'apple-developer-domain-association.txt';

    public function testLegacySuffixIsCatalogedAsAVendorEntry(): void
    {
        $entry = Registry::default()->get(self::ID);

        self::assertInstanceOf(Entry::class, $entry);
        self::assertSame(Category::Identity, $entry->category);
        self::assertNull($entry->status);
    }

    public function testCatalogEntryDoesNotCreatePublications(): void
    {
        $config = Configuration::fromArray([]);
        $origins = [
            ['https://example.com', ValidationProfile::Strict],
            ['http://localhost:8080', ValidationProfile::Development],
        ];
        $resolver = new EndpointResolver(['https://example.com' => [], 'http://localhost:8080' => []]);
        foreach ($origins as [$origin, $profile]) {
            self::assertSame([], PublicationPlan::fromConfiguration($config, $origin, profile: $profile)->files);
            self::assertNull($resolver->resolve(new EndpointContext($origin, 'GET', '/.well-known/' . self::ID)));
        }
    }

    public function testLegacySuffixCannotBeEnabledViaDocumentConfiguration(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Expected a supported endpoint mapped to its configuration.');

        Configuration::fromArray(['endpoints' => [self::ID => ['enabled' => true]]]);
    }
}
