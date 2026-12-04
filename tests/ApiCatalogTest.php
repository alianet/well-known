<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\InvalidDocument;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Http\Endpoint;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ApiCatalogTest extends TestCase
{
    private const ORIGIN = 'https://example.test';
    private const PATH = '/.well-known/api-catalog';
    private const URL = self::ORIGIN . self::PATH;

    public function testHeadAdvertisesTheCatalogForTheConfiguredOrigin(): void
    {
        $document = Standard::ApiCatalog->provide([
            'anchor' => self::URL,
            'urls' => ['https://developer.example.test/api', 'https://partner.example.test/api'],
        ]);
        $resolver = new EndpointResolver([self::ORIGIN => [Endpoint::discovery($document, self::ORIGIN)]]);
        $get = $resolver->resolve(new EndpointContext(self::ORIGIN, 'GET', self::PATH));
        $head = $resolver->resolve(new EndpointContext(self::ORIGIN, 'HEAD', self::PATH));

        self::assertNotNull($get);
        self::assertNotNull($head);
        self::assertSame(200, $head->statusCode);
        self::assertSame($get->headers, $head->headers);
        self::assertSame(['<' . self::URL . '>; rel="api-catalog"'], $head->headers['Link']);
        self::assertSame(['no-store'], $head->headers['Cache-Control']);
        self::assertArrayNotHasKey('Access-Control-Allow-Origin', $head->headers);
        self::assertSame('', $head->body);
        self::assertNull($resolver->resolve(new EndpointContext('https://other.test', 'HEAD', self::PATH)));
        self::assertNull($resolver->resolve(new EndpointContext(self::ORIGIN, 'HEAD', self::PATH . '/')));

        $post = $resolver->resolve(new EndpointContext(self::ORIGIN, 'POST', self::PATH));
        self::assertNotNull($post);
        self::assertSame(405, $post->statusCode);
        self::assertSame(['GET, HEAD'], $post->headers['Allow']);
        self::assertArrayNotHasKey('Link', $post->headers);
    }

    public function testEquivalentDefaultPortPreservesTheExactCatalogLink(): void
    {
        $anchor = self::ORIGIN . ':443' . self::PATH;
        $document = Standard::ApiCatalog->provide(['anchor' => $anchor, 'urls' => ['https://example.test/api']]);
        $resolver = new EndpointResolver([self::ORIGIN => [Endpoint::discovery($document, self::ORIGIN)]]);

        $result = $resolver->resolve(new EndpointContext(self::ORIGIN, 'GET', self::PATH));

        self::assertSame(['<' . $anchor . '>; rel="api-catalog"'], $result?->headers['Link']);
        self::assertStringContainsString($anchor, $result->body);
    }

    /** @return iterable<string, array{string, list<string>, string}> */
    public static function invalidCatalogs(): iterable
    {
        yield 'anchor on another host' => [
            'https://other.test' . self::PATH,
            ['https://example.test/api'],
            'origin_mismatch',
        ];
        yield 'encoded newline in anchor' => [
            self::URL . '%0d%0a',
            ['https://example.test/api'],
            'invalid_https_url',
        ];
        yield 'empty catalog' => [self::URL, [], 'list_required'];
    }

    /** @param list<string> $urls */
    #[DataProvider('invalidCatalogs')]
    public function testInvalidCatalogCannotBePublished(string $anchor, array $urls, string $code): void
    {
        $document = Standard::ApiCatalog->provide(['anchor' => $anchor, 'urls' => $urls]);
        $this->expectException(InvalidDocument::class);
        try {
            Endpoint::discovery($document, self::ORIGIN);
        } catch (InvalidDocument $error) {
            self::assertSame($code, $error->issue->code);

            throw $error;
        }
    }
}
