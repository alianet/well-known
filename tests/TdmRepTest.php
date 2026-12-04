<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\Configuration;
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

final class TdmRepTest extends TestCase
{
    private const string PATH = '/.well-known/tdmrep.json';

    private const array RULES = [
        ['location' => '/Archive/*%2a%24$', 'tdm-reservation' => 0, 'tdm-policy' => 'HTTP://Policy.example:80/A%2fb#Terms'],
        ['location' => '/', 'tdm-reservation' => 1],
    ];

    /** @return iterable<string, array{ValidationProfile, string, string}> */
    public static function origins(): iterable
    {
        $origins = [
            'HTTP://Example.com:80' => 'http://example.com',
            'HTTPS://Example.com:443' => 'https://example.com',
            'http://localhost:8080' => 'http://localhost:8080',
            'http://web' => 'http://web:80',
            'https://web:8443' => 'https://web:8443',
            'https://service.test' => 'https://service.test:443',
            'http://127.0.0.1:8080' => 'http://127.0.0.1:8080',
            'https://[::1]:8443' => 'https://[::1]:8443',
        ];
        foreach (ValidationProfile::cases() as $profile) {
            foreach ($origins as $origin => $equivalent) {
                yield "$profile->value $origin" => [$profile, $origin, $equivalent];
            }
        }
    }

    /** @return iterable<string, array{ValidationProfile, string, bool}> */
    public static function malformedOrigins(): iterable
    {
        foreach (ValidationProfile::cases() as $profile) {
            foreach (['https://web/', 'ftp://web', 'http://user@web', 'http://web:0', 'http://web:65536',
                'http://[xyz]', 'https://web?q=1', 'https://web#frag', 'http://0177.0.0.1'] as $origin) {
                yield "static $profile->value $origin" => [$profile, $origin, true];
                yield "dynamic $profile->value $origin" => [$profile, $origin, false];
            }
        }
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function invalidRules(): iterable
    {
        $valid = ['location' => '/', 'tdm-reservation' => 1];
        yield 'missing rules' => [[]];
        yield 'map instead of list' => [['rules' => ['x' => $valid]]];
        yield 'non-object rule' => [['rules' => ['/']]];
        yield 'missing location' => [['rules' => [['tdm-reservation' => 1]]]];
        yield 'missing reservation' => [['rules' => [['location' => '/']]]];
        yield 'unknown field' => [['rules' => [$valid + ['extra' => true]]]];
        foreach ([2, -1, '1', 1.0, true, null] as $i => $value) {
            yield "reservation $i" => [['rules' => [['tdm-reservation' => $value] + $valid]]];
        }
        foreach (['https://web/foo', 'relative', '//web/foo', '/%z0', '/%0a', "/a\n", '/a#b', '/a?b', '/a$b'] as $i => $value) {
            yield "location $i" => [['rules' => [['location' => $value] + $valid]]];
        }
        $invalidUrls = ['/policy', 'https://user:pass@web/a', 'javascript:alert(1)', 'http://host:0', 'https://web/%0d', null];
        foreach ($invalidUrls as $i => $url) {
            yield "policy $i" => [['rules' => [$valid + ['tdm-policy' => $url]]]];
        }
    }

    #[DataProvider('origins')]
    public function testStaticAndDynamicDiscovery(ValidationProfile $profile, string $origin, string $equivalent): void
    {
        $standard = Standard::TdmRep;
        $configuration = self::configuration();
        $document = $configuration->documents[$standard->value];
        self::assertNull($standard->publicationOriginIssue($origin, $profile));

        $plan = PublicationPlan::fromConfiguration($configuration, $origin, profile: $profile);
        $file = $plan->files[substr(self::PATH, 1)];
        self::assertSame('application/json', $file->mediaType);
        self::assertSame(self::RULES, json_decode($file->body, true, flags: \JSON_THROW_ON_ERROR));

        $resolver = new EndpointResolver([$origin => [Endpoint::discovery($document, $origin, $profile)]]);
        $get = $resolver->resolve(new EndpointContext($equivalent, 'GET', self::PATH, 'ignored=1'));
        self::assertNotNull($get);
        self::assertSame(200, $get->statusCode);
        self::assertSame($file->body, $get->body);
        self::assertSame(['Content-Type' => ['application/json'], 'Cache-Control' => ['no-store']], $get->headers);

        $head = $resolver->resolve(new EndpointContext($equivalent, 'HEAD', self::PATH));
        self::assertSame(200, $head?->statusCode);
        self::assertSame('', $head->body);
        $post = $resolver->resolve(new EndpointContext($equivalent, 'POST', self::PATH));
        self::assertSame(405, $post?->statusCode);
        self::assertSame(['GET, HEAD'], $post->headers['Allow']);

        $parsed = Origin::fromString($equivalent);
        self::assertNull($resolver->resolve(new EndpointContext(
            "$parsed->scheme://$parsed->host:8081",
            'GET',
            self::PATH,
        )));
        self::assertNull($resolver->resolve(new EndpointContext('https://unconfigured.example', 'GET', self::PATH)));
        self::assertNull($resolver->resolve(new EndpointContext($equivalent, 'GET', self::PATH . '/')));
        self::assertNull($resolver->resolve(new EndpointContext($equivalent, 'GET', strtoupper(self::PATH))));
    }

    #[DataProvider('malformedOrigins')]
    public function testMalformedOriginFailsInBothModes(ValidationProfile $profile, string $origin, bool $static): void
    {
        $configuration = self::configuration();
        $this->expectException(InvalidArgumentException::class);
        if ($static) {
            PublicationPlan::fromConfiguration($configuration, $origin, profile: $profile);
        } else {
            Endpoint::discovery($configuration->documents[Standard::TdmRep->value], $origin, $profile);
        }
    }

    /** @param array<string, mixed> $fields */
    #[DataProvider('invalidRules')]
    public function testInvalidRulesFailInEveryProfile(array $fields): void
    {
        $standard = Standard::TdmRep;
        foreach (ValidationProfile::cases() as $profile) {
            self::assertFalse($standard->validate($standard->provide($fields), profile: $profile)->isValid());
        }
    }

    public function testEmptyRulesRenderAsAnArrayAndConfigurationIsOptIn(): void
    {
        $standard = Standard::TdmRep;
        self::assertSame("[]\n", $standard->render($standard->provide(['rules' => []]))->body);
        self::assertSame([], Configuration::fromArray(['endpoints' => [$standard->value => []]])->documents);
        self::assertNull((new EndpointResolver([]))->resolve(new EndpointContext('https://web', 'GET', self::PATH)));

        $this->expectException(InvalidArgumentException::class);
        Endpoint::redirect(Route::TdmRep, '/elsewhere');
    }

    public function testOversizedDocumentIsRejected(): void
    {
        $standard = Standard::TdmRep;
        $rules = array_fill(0, 1000, ['location' => '/' . str_repeat('a', 256), 'tdm-reservation' => 1]);
        self::assertFalse($standard->validate($standard->provide(['rules' => $rules]))->isValid());
    }

    private static function configuration(): Configuration
    {
        return Configuration::fromArray(['endpoints' => [
            Standard::TdmRep->value => ['enabled' => true, 'rules' => self::RULES],
        ]]);
    }
}
