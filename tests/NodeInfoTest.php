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

final class NodeInfoTest extends TestCase
{
    private const string PATH = '/.well-known/nodeinfo';
    private const string REL = 'http://nodeinfo.diaspora.software/ns/schema/2.1';
    private const array FIELDS = ['urls' => ['HTTPS://SCHEMA.example.com:443/info%2F2.1?q=1']];
    private const string BODY = '{"links":[{"rel":"' . self::REL . '","href":"' . self::FIELDS['urls'][0] . '"}]}' . "\n";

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
        $standard = Standard::NodeInfo;
        $parsed = Origin::fromString($origin);
        self::assertSame($canonical, $parsed->canonical());
        self::assertSame($canonical, Origin::fromString($alias)->canonical());
        $disabled = Configuration::fromArray(['endpoints' => [$standard->value => self::FIELDS]]);
        self::assertSame([], PublicationPlan::fromConfiguration($disabled, $origin, profile: $profile)->files);

        $fields = $severity === Severity::Warning ? ['urls' => [$origin . '/schema']] : self::FIELDS;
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
        self::assertSame(['Content-Type' => ['application/json'], 'Cache-Control' => ['no-store']], $get->headers);
        self::assertSame('application/json', $file->mediaType);
        $expected = $severity === Severity::Warning
            ? str_replace(self::FIELDS['urls'][0], $origin . '/schema', self::BODY)
            : self::BODY;
        self::assertSame($expected, $file->body);
        self::assertSame($file->body, $get->body);
        $head = $resolver->resolve(new EndpointContext($alias, 'HEAD', self::PATH));
        self::assertNotNull($head);
        self::assertSame(200, $head->statusCode);
        self::assertSame($get->headers, $head->headers);
        self::assertSame('', $head->body);
        $post = $resolver->resolve(new EndpointContext($alias, 'POST', self::PATH));
        self::assertNotNull($post);
        self::assertSame(405, $post->statusCode);
        self::assertSame(['GET, HEAD'], $post->headers['Allow']);
        foreach ([self::PATH . '/extra', '/.well-known/NodeInfo', '/.well-known/%6eodeinfo'] as $path) {
            self::assertNull($resolver->resolve(new EndpointContext($alias, 'GET', $path)));
        }
        self::assertNull($resolver->resolve(new EndpointContext($alias . '/', 'GET', self::PATH)));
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
            [[], 'urls'],
            [['urls' => []], 'urls'],
            [['urls' => ['href' => 'https://host/schema']], 'urls'],
            [['urls' => [42]], 'urls.0.href'],
            [['rel' => self::REL] + self::FIELDS, 'rel'],
        ];
        foreach ([
            '/nodeinfo/2.1', '//host/schema', 'ftp://host/schema', 'http://user:pass@web/schema',
            'https://host/schema#fragment', 'https://host/%0a', 'http://web/%ZZ',
            "http://host/\n", 'https://host:0/schema', 'http://web:65536/schema',
            'http://127.1/schema', 'http://[::zz]/schema', 'https://0x7f000001/schema',
        ] as $url) {
            $cases[] = [['urls' => [$url]], 'urls.0.href'];
        }

        foreach (ValidationProfile::cases() as $profile) {
            foreach ($cases as [$fields, $path]) {
                $document = Standard::NodeInfo->provide($fields);
                $result = Standard::NodeInfo->validate($document, profile: $profile);
                self::assertFalse($result->isValid());
                self::assertSame($path, $result->issues[0]->path);
            }
        }
    }

    public function testSchemaUrlsPreserveSpellingOrderAndIndependentTransportRules(): void
    {
        $standard = Standard::NodeInfo;
        $urls = ['http://WEB:80/schema?version=2.1', 'https://[::1]:8443/other', 'http://127.0.0.1:8080/schema'];
        $config = Configuration::fromArray(['endpoints' => [
            $standard->value => ['enabled' => true, 'urls' => $urls],
        ]]);
        $document = $config->documents[$standard->value];
        $origin = 'https://example.com:443';
        foreach (ValidationProfile::cases() as $profile) {
            $result = $standard->validate($document, profile: $profile);
            self::assertSame('urls.0.href', $result->issues[0]->path);
            if ($profile === ValidationProfile::Strict) {
                self::assertFalse($result->isValid());
                continue;
            }

            self::assertTrue($result->isValid());
            self::assertSame([Severity::Warning, Severity::Warning], array_column($result->issues, 'severity'));
            self::assertSame('urls.2.href', $result->issues[1]->path);
            $plan = PublicationPlan::fromConfiguration($config, $origin, profile: $profile);
            $resolver = new EndpointResolver([$origin => [Endpoint::discovery($document, $origin, $profile)]]);
            $request = new EndpointContext('https://example.com', 'GET', self::PATH, 'rel=ignored');
            $response = $resolver->resolve($request);
            self::assertNotNull($response);
            self::assertSame($plan->files[substr(self::PATH, 1)]->body, $response->body);
            $links = array_map(static fn(string $url): array => ['rel' => self::REL, 'href' => $url], $urls);
            self::assertSame(['links' => $links], json_decode($response->body, true, flags: \JSON_THROW_ON_ERROR));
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
            Standard::NodeInfo->value => ['enabled' => true] + self::FIELDS,
        ]]);
        $this->expectException(InvalidArgumentException::class);
        if ($mode === 'static') {
            PublicationPlan::fromConfiguration($config, $origin, profile: $profile);
        } else {
            Endpoint::discovery($config->documents[Standard::NodeInfo->value], $origin, $profile);
        }
    }

    public function testOversizedDiscoveryDocumentIsRejected(): void
    {
        $url = 'https://example.com/' . str_repeat('a', 256 * 1024);
        $standard = Standard::NodeInfo;
        $result = $standard->validate($standard->provide(['urls' => [$url]]));

        self::assertFalse($result->isValid());
        self::assertSame('document_too_large', $result->issues[0]->code);
    }

    public function testRedirectModeIsUnavailable(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Endpoint::redirect(Route::NodeInfo, 'https://example.net/.well-known/nodeinfo');
    }
}
