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

final class GpcTest extends TestCase
{
    private const string PATH = '/.well-known/gpc.json';
    private const array FIELDS = ['gpc' => false, 'lastUpdate' => '2024-02-29T23:59:59.123+01:00'];
    private const string BODY = "{\"gpc\":false,\"lastUpdate\":\"2024-02-29T23:59:59.123+01:00\"}\n";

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
        $standard = Standard::Gpc;
        $parsed = Origin::fromString($origin);
        self::assertSame($canonical, $parsed->canonical());
        self::assertSame($canonical, Origin::fromString($alias)->canonical());
        $disabled = Configuration::fromArray(['endpoints' => [$standard->value => self::FIELDS]]);
        self::assertSame([], PublicationPlan::fromConfiguration($disabled, $origin, profile: $profile)->files);

        $config = Configuration::fromArray(['endpoints' => [$standard->value => ['enabled' => true] + self::FIELDS]]);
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
        self::assertSame(self::BODY, $file->body);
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
        foreach ([self::PATH . '/extra', '/.well-known/GPC.json', '/.well-known/%67pc.json'] as $path) {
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
            [[], 'gpc'],
            [['gpc' => 1] + self::FIELDS, 'gpc'],
            [['gpc' => 'false'] + self::FIELDS, 'gpc'],
            [['gpc' => false], 'lastUpdate'],
            [['lastUpdate' => '2025-02-29'] + self::FIELDS, 'lastUpdate'],
            [['lastUpdate' => '2024-02-29T24:00:00Z'] + self::FIELDS, 'lastUpdate'],
            [['lastUpdate' => "2024-02-29\n"] + self::FIELDS, 'lastUpdate'],
            [['extra' => 'unexpected'] + self::FIELDS, 'extra'],
        ];
        foreach (ValidationProfile::cases() as $profile) {
            foreach ($cases as [$fields, $path]) {
                $document = Standard::Gpc->provide($fields);
                $result = Standard::Gpc->validate($document, profile: $profile);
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
            Standard::Gpc->value => ['enabled' => true] + self::FIELDS,
        ]]);
        $this->expectException(InvalidArgumentException::class);
        if ($mode === 'static') {
            PublicationPlan::fromConfiguration($config, $origin, profile: $profile);
        } else {
            Endpoint::discovery($config->documents[Standard::Gpc->value], $origin, $profile);
        }
    }

    public function testRedirectModeIsUnavailable(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Endpoint::redirect(Route::Gpc, 'https://example.net/.well-known/gpc.json');
    }
}
