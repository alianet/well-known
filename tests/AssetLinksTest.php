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
use Alianet\WellKnown\Http\Route;
use Alianet\WellKnown\StaticPublishing\PublicationPlan;
use Alianet\WellKnown\Tests\Fixtures\DocumentFixtures;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AssetLinksTest extends TestCase
{
    private const string ID = 'assetlinks.json';
    private const string PATH = '/.well-known/' . self::ID;

    /** @return iterable<string, array{string, ValidationProfile}> */
    public static function origins(): iterable
    {
        yield 'strict' => ['https://example.test', ValidationProfile::Strict];
        yield 'strict custom port' => ['https://example.test:8443', ValidationProfile::Strict];
        yield 'localhost' => ['http://localhost:8080', ValidationProfile::Development];
        yield 'Docker service' => ['http://web:8080', ValidationProfile::Development];
        yield 'IPv4' => ['http://127.0.0.1:8080', ValidationProfile::Development];
        yield 'IPv6' => ['http://[::1]:8080', ValidationProfile::Testing];
    }

    #[DataProvider('origins')]
    public function testStaticAndHttpPublication(string $origin, ValidationProfile $profile): void
    {
        $fields = ['statements' => [
            [
                'relation' => ['delegate_permission/custom2', 'delegate_permission/common.get_login_creds'],
                'target' => ['namespace' => 'web', 'site' => 'http://login.example.test:8080'],
            ],
        ]];
        $config = Configuration::fromArray(['endpoints' => [self::ID => ['enabled' => true] + $fields]]);
        $plan = PublicationPlan::fromConfiguration($config, $origin, profile: $profile);
        $resolver = new EndpointResolver([
            $origin => [Endpoint::discovery($config->documents[self::ID], $origin, $profile)],
        ]);
        $get = $resolver->resolve(new EndpointContext($origin, 'GET', self::PATH));
        $head = $resolver->resolve(new EndpointContext($origin, 'HEAD', self::PATH));
        $post = $resolver->resolve(new EndpointContext($origin, 'POST', self::PATH));

        self::assertNotNull($get);
        self::assertNotNull($head);
        self::assertNotNull($post);
        self::assertSame(200, $get->statusCode);
        self::assertSame($fields['statements'], json_decode($get->body, true, flags: \JSON_THROW_ON_ERROR));
        self::assertSame(['Content-Type' => ['application/json'], 'Cache-Control' => ['no-store']], $get->headers);
        $file = $plan->files[substr(self::PATH, 1)];
        self::assertSame($get->body, $file->body);
        self::assertSame('application/json', $file->mediaType);
        self::assertSame(200, $head->statusCode);
        self::assertSame($get->headers, $head->headers);
        self::assertSame('', $head->body);
        self::assertSame(405, $post->statusCode);
        self::assertSame(['GET, HEAD'], $post->headers['Allow']);
        self::assertNull($resolver->resolve(new EndpointContext('https://other.example.test', 'GET', self::PATH)));
        self::assertNull($resolver->resolve(new EndpointContext($origin, 'GET', self::PATH . '/extra')));
    }

    public function testStrictRejectsHttpAndPreviewWarns(): void
    {
        $origin = 'http://web:8080';
        $standard = Standard::AssetLinks;
        self::assertSame(Severity::Error, $standard->publicationOriginIssue($origin)?->severity);
        self::assertSame(
            Severity::Warning,
            $standard->publicationOriginIssue($origin, ValidationProfile::Development)?->severity,
        );

        $document = $standard->provide(DocumentFixtures::valid()[self::ID]);
        $this->expectException(InvalidDocument::class);
        $this->expectExceptionMessage('Android App Links requires publication over HTTPS');
        Endpoint::discovery($document, $origin);
    }

    public function testDisabledEndpointCreatesNoFileOrRoute(): void
    {
        $origin = 'https://example.test';
        $config = Configuration::fromArray(['endpoints' => [self::ID => []]]);

        self::assertSame([], PublicationPlan::fromConfiguration($config, $origin)->files);
        self::assertNull((new EndpointResolver())->resolve(new EndpointContext($origin, 'GET', self::PATH)));
    }

    public function testPreviewRejectsMalformedOrigin(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Standard::AssetLinks->publicationOriginIssue('http://web:8080/path', ValidationProfile::Development);
    }

    public function testRedirectModeIsUnavailable(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Endpoint::redirect(Route::AssetLinks, 'https://other.example.test/assetlinks.json');
    }

    /** @return iterable<string, array{array<string, string>, string}> */
    public static function invalidTargets(): iterable
    {
        yield 'path' => [['site' => 'https://example.test/path'], 'site'];
        yield 'trailing slash' => [['site' => 'https://example.test/'], 'site'];
        yield 'query' => [['site' => 'https://example.test?'], 'site'];
        yield 'fragment' => [['site' => 'https://example.test#value'], 'site'];
        yield 'credentials' => [['site' => 'https://user:password@example.test'], 'site'];
        yield 'default port' => [['site' => 'https://example.test:443'], 'site'];
        yield 'single label' => [['site' => 'http://web:8080'], 'site'];
        yield 'IP address' => [['site' => 'http://127.0.0.1'], 'site'];
        yield 'private key field' => [['site' => 'https://example.test', 'private_key' => 'key'], 'private_key'];
    }

    /** @param array<string, string> $target */
    #[DataProvider('invalidTargets')]
    public function testMalformedWebTargetCannotBePublished(array $target, string $field): void
    {
        $document = Standard::AssetLinks->provide(['statements' => [[
            'relation' => ['delegate_permission/common.get_login_creds'],
            'target' => ['namespace' => 'web'] + $target,
        ]]]);
        foreach (ValidationProfile::cases() as $profile) {
            try {
                Endpoint::discovery($document, 'https://example.test', $profile);
                self::fail('An invalid web target must not be published.');
            } catch (InvalidDocument $error) {
                self::assertSame('statements.0.target.' . $field, $error->issue->path);
            }
        }
    }
}
