<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\Configuration;
use Alianet\WellKnown\Document\InvalidDocument;
use Alianet\WellKnown\Document\Severity;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Endpoint;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResolver;
use Alianet\WellKnown\Http\Origin;
use Alianet\WellKnown\Http\Route;
use Alianet\WellKnown\StaticPublishing\PublicationPlan;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FundingTest extends TestCase
{
    private const string PATH = '/.well-known/funding-manifest-urls';
    private const array URLS = [
        'https://Manifest.example.net:443/Org/%66unding.json?ref=Main',
        'https://manifest.example.net/Org/funding.json?ref=Main',
    ];

    /** @return iterable<string, array{ValidationProfile, string, string, string, ?Severity}> */
    public static function origins(): iterable
    {
        $origins = [
            'https://project.example.com' => ['HTTPS://PROJECT.example.com:443', 'https://project.example.com'],
            'https://project.example.com:443' => ['https://project.example.com', 'https://project.example.com'],
            'https://project.example.com:8443' => ['https://project.example.com:8443', 'https://project.example.com:8443'],
            'https://web:8443' => ['https://web:8443', 'https://web:8443'],
            'https://localhost' => ['https://localhost:443', 'https://localhost'],
            'https://127.0.0.1' => ['https://127.0.0.1:443', 'https://127.0.0.1'],
            'https://[::1]:8443' => ['https://[::1]:8443', 'https://[::1]:8443'],
            'http://project.example.com' => ['http://project.example.com:80', 'http://project.example.com'],
            'http://project.example.com:80' => ['http://project.example.com', 'http://project.example.com'],
            'http://localhost:8080' => ['http://localhost:8080', 'http://localhost:8080'],
            'http://web:8080' => ['http://WEB:8080', 'http://web:8080'],
            'http://127.0.0.1:8080' => ['http://127.0.0.1:8080', 'http://127.0.0.1:8080'],
            'http://[::1]:8080' => ['http://[::1]:8080', 'http://[::1]:8080'],
        ];
        foreach (ValidationProfile::cases() as $profile) {
            foreach ($origins as $origin => [$alias, $canonical]) {
                $severity = str_starts_with($origin, 'https:')
                    ? null
                    : ($profile === ValidationProfile::Strict ? Severity::Error : Severity::Warning);
                yield "$profile->value $origin" => [$profile, $origin, $alias, $canonical, $severity];
            }
        }
    }

    #[DataProvider('origins')]
    public function testPublication(
        ValidationProfile $profile,
        string $origin,
        string $alias,
        string $canonical,
        ?Severity $severity,
    ): void {
        $standard = Standard::Funding;
        $fields = ['urls' => self::URLS];
        $parsed = Origin::fromString($origin);
        self::assertSame($canonical, $parsed->canonical());
        self::assertSame($canonical, Origin::fromString($alias)->canonical());
        $disabled = Configuration::fromArray(['endpoints' => [$standard->value => $fields]]);
        self::assertSame([], PublicationPlan::fromConfiguration($disabled, $origin, profile: $profile)->files);

        $config = Configuration::fromArray(['endpoints' => [$standard->value => ['enabled' => true] + $fields]]);
        $document = $config->documents[$standard->value];
        self::assertSame($severity, $standard->publicationOriginIssue($origin, $profile)?->severity);
        if ($severity === Severity::Error) {
            $publishers = [
                static fn() => PublicationPlan::fromConfiguration($config, $origin, profile: $profile),
                static fn() => Endpoint::discovery($document, $origin, $profile),
            ];
            foreach ($publishers as $publish) {
                try {
                    $publish();
                    self::fail('Strict publication must reject HTTP origins.');
                } catch (InvalidDocument $error) {
                    self::assertSame('invalid_origin', $error->issue->code);
                }
            }

            return;
        }

        $plan = PublicationPlan::fromConfiguration($config, $origin, profile: $profile);
        $file = $plan->files[substr(self::PATH, 1)];
        $resolver = new EndpointResolver([$origin => [Endpoint::discovery($document, $origin, $profile)]]);
        $get = $resolver->resolve(new EndpointContext($alias, 'GET', self::PATH));
        self::assertNotNull($get);
        self::assertSame(200, $get->statusCode);
        self::assertSame(['Content-Type' => ['text/plain'], 'Cache-Control' => ['no-store']], $get->headers);
        self::assertSame('text/plain', $file->mediaType);
        self::assertSame(implode("\n", self::URLS) . "\n", $file->body);
        self::assertSame($file->body, $get->body);
        $head = $resolver->resolve(new EndpointContext($alias, 'HEAD', self::PATH));
        self::assertNotNull($head);
        self::assertSame(200, $head->statusCode);
        self::assertSame($get->headers, $head->headers);
        self::assertSame('', $head->body);
        self::assertSame(405, $resolver->resolve(new EndpointContext($alias, 'POST', self::PATH))?->statusCode);
        foreach ([self::PATH . '/extra', strtoupper(self::PATH), '/.well-known/%66unding-manifest-urls'] as $path) {
            self::assertNull($resolver->resolve(new EndpointContext($alias, 'GET', $path)));
        }
        self::assertNull($resolver->resolve(new EndpointContext('https://other.example.com', 'GET', self::PATH)));
        $otherPort = "$parsed->scheme://$parsed->host:444";
        self::assertNull($resolver->resolve(new EndpointContext($otherPort, 'GET', self::PATH)));
        $otherScheme = $parsed->scheme === 'https' ? 'http' : 'https';
        self::assertNull($resolver->resolve(new EndpointContext(
            "$otherScheme://$parsed->host:$parsed->port",
            'GET',
            self::PATH,
        )));
    }

    public function testInvalidDocumentFieldsFailInEveryProfile(): void
    {
        $cases = [
            [[], 'url'],
            [['urls' => []], 'urls'],
            [['urls' => ['first' => self::URLS[0]]], 'urls'],
            [['url' => self::URLS[0], 'urls' => self::URLS], 'urls'],
            [['extra' => 'unexpected'], 'extra'],
        ];
        $invalidUrls = [
            null,
            'http://example.org/funding.json',
            'https://127.0.0.1/funding.json',
            'https://user:secret@example.org/funding.json',
            'https://example.org:0/funding.json',
            'https://example.org/funding.json#fragment',
            'https://example.org/%0d%0a',
            "https://example.org/funding.json\nhttps://other.example.org/funding.json",
            ' https://example.org/funding.json',
            '-----BEGIN PRIVATE KEY-----',
        ];
        foreach ($invalidUrls as $invalid) {
            $cases[] = [['urls' => [self::URLS[0], $invalid]], 'urls.1'];
        }
        foreach (ValidationProfile::cases() as $profile) {
            foreach ($cases as [$fields, $path]) {
                $document = Standard::Funding->provide($fields);
                $result = Standard::Funding->validate($document, profile: $profile);
                self::assertFalse($result->isValid());
                self::assertSame($path, $result->issues[0]->path);
            }
        }
    }

    /** @return iterable<string, array{string, ValidationProfile, string}> */
    public static function malformedOrigins(): iterable
    {
        $origins = [
            'ftp://example.com', 'https://project.example.com/', 'http://web?query',
            'https://localhost#fragment', 'http://user:password@web',
            'http://web:0', 'https://web:65536', 'http://[::zz]', 'http://127.1',
        ];
        foreach (ValidationProfile::cases() as $profile) {
            foreach ($origins as $origin) {
                foreach (['static', 'dynamic'] as $mode) {
                    yield "$profile->value $mode $origin" => [$origin, $profile, $mode];
                }
            }
        }
    }

    #[DataProvider('malformedOrigins')]
    public function testMalformedOrigin(string $origin, ValidationProfile $profile, string $mode): void
    {
        $config = Configuration::fromArray(['endpoints' => [
            Standard::Funding->value => ['enabled' => true, 'urls' => self::URLS],
        ]]);
        $this->expectException(InvalidArgumentException::class);
        if ($mode === 'static') {
            PublicationPlan::fromConfiguration($config, $origin, profile: $profile);
        } else {
            Endpoint::discovery($config->documents[Standard::Funding->value], $origin, $profile);
        }
    }

    public function testRedirectModeIsUnavailable(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Endpoint::redirect(Route::Funding, 'https://example.net/funding.json');
    }
}
