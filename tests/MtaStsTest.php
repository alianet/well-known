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

final class MtaStsTest extends TestCase
{
    private const string PATH = '/.well-known/mta-sts.txt';

    /** @return iterable<string, array{string, ?string, bool, ValidationProfile, string}> */
    public static function origins(): iterable
    {
        $origins = [
            'HTTPS://MTA-STS.Example.COM:443' => ['https://mta-sts.example.com', true],
            'https://mta-sts.example.com' => ['https://mta-sts.example.com', true],
            'https://mta-sts.mail.example.com' => ['https://mta-sts.mail.example.com', true],
            'https://mta-sts.example.com:8443' => ['https://mta-sts.example.com:8443', false],
            'http://mta-sts.example.com' => ['http://mta-sts.example.com', false],
            'http://mta-sts.example.com:80' => ['http://mta-sts.example.com', false],
            'https://example.com' => ['https://example.com', false],
            'https://mail.mta-sts.example.com' => ['https://mail.mta-sts.example.com', false],
            'https://mta-sts-other.example.com' => ['https://mta-sts-other.example.com', false],
            'https://mta-sts.web' => ['https://mta-sts.web', false],
            'https://mta-sts.example.test' => ['https://mta-sts.example.test', false],
            'https://mta-sts.mail.internal' => ['https://mta-sts.mail.internal', false],
            'https://mta-sts.localhost' => ['https://mta-sts.localhost', false],
            'http://localhost:8080' => ['http://localhost:8080', false],
            'http://web:8080' => ['http://web:8080', false],
            'https://127.0.0.1' => ['https://127.0.0.1', false],
            'https://[::1]' => ['https://[::1]', false],
            'http://127.0.0.1:8080' => ['http://127.0.0.1:8080', false],
            'http://[::1]:8080' => ['http://[::1]:8080', false],
            'https://user@mta-sts.example.com' => [null, false],
            'https://mta-sts.example.com/' => [null, false],
            'https://mta-sts.example.com?policy' => [null, false],
            'https://mta-sts.example.com#policy' => [null, false],
            'https://mta-sts.example.com:65536' => [null, false],
            'https://mta-sts..example.com' => [null, false],
            'https://[::1' => [null, false],
        ];

        foreach ($origins as $origin => [$canonical, $strict]) {
            foreach (ValidationProfile::cases() as $profile) {
                foreach (['enforce', 'testing', 'none'] as $mode) {
                    yield "$origin $profile->value $mode" => [$origin, $canonical, $strict, $profile, $mode];
                }
            }
        }
    }

    #[DataProvider('origins')]
    public function testStaticAndDynamicPublication(
        string $origin,
        ?string $canonical,
        bool $strict,
        ValidationProfile $profile,
        string $mode,
    ): void {
        $standard = Standard::MtaSts;
        $fields = ['policy_mode' => $mode, 'max_age' => 31557600];
        if ($mode !== 'none') {
            $fields['mx'] = ['Mx.Example.com', '*.xn--bcher-kva.example'];
        }
        $config = Configuration::fromArray(['endpoints' => [$standard->value => ['enabled' => true] + $fields]]);
        $document = $config->documents[$standard->value];

        self::assertSame($canonical, Origin::tryFromString($origin)?->canonical());
        if ($canonical === null || (!$strict && $profile === ValidationProfile::Strict)) {
            foreach ([
                fn() => PublicationPlan::fromConfiguration($config, $origin, profile: $profile),
                fn() => Endpoint::discovery($document, $origin, $profile),
            ] as $publish) {
                try {
                    $publish();
                    self::fail('Expected publication to fail.');
                } catch (InvalidArgumentException $exception) {
                    if ($canonical === null) {
                        self::assertSame(InvalidArgumentException::class, $exception::class);
                    } else {
                        self::assertInstanceOf(InvalidDocument::class, $exception);
                        self::assertSame('invalid_origin', $exception->issue->code);
                    }
                }
            }

            return;
        }

        self::assertSame(
            $strict ? null : Severity::Warning,
            $standard->publicationOriginIssue($origin, $profile)?->severity,
        );
        $plan = PublicationPlan::fromConfiguration($config, $origin, profile: $profile);
        self::assertSame(['.well-known/mta-sts.txt'], array_keys($plan->files));
        $file = $plan->files['.well-known/mta-sts.txt'];
        $mx = $mode === 'none' ? '' : "mx: Mx.Example.com\r\nmx: *.xn--bcher-kva.example\r\n";
        self::assertSame("version: STSv1\r\nmode: $mode\r\n{$mx}max_age: 31557600\r\n", $file->body);

        $resolver = new EndpointResolver([$origin => [Endpoint::discovery($document, $origin, $profile)]]);
        $response = $resolver->resolve(new EndpointContext($canonical, 'GET', self::PATH));
        self::assertSame(200, $response?->statusCode);
        self::assertSame($file->body, $response->body);
        self::assertSame('text/plain; charset=us-ascii', $file->mediaType);
        self::assertSame([
            'Content-Type' => [$file->mediaType],
            'Cache-Control' => ['no-store'],
        ], $response->headers);
        $head = $resolver->resolve(new EndpointContext($canonical, 'HEAD', self::PATH));
        self::assertSame(200, $head?->statusCode);
        self::assertSame($response->headers, $head->headers);
        self::assertSame('', $head->body);
        self::assertSame(405, $resolver->resolve(new EndpointContext($canonical, 'POST', self::PATH))?->statusCode);
        self::assertNull($resolver->resolve(new EndpointContext($canonical, 'GET', '/.well-known/MTA-STS.txt')));
        self::assertNull($resolver->resolve(new EndpointContext('https://other.example.com', 'GET', self::PATH)));
        self::assertNull($resolver->resolve(new EndpointContext(
            'https://mta-sts.example.com:8444',
            'GET',
            self::PATH,
        )));
    }

    public function testDisabledDefaultAndNoRedirectMode(): void
    {
        $config = Configuration::fromArray(['endpoints' => ['mta-sts.txt' => []]]);
        self::assertSame([], $config->documents);
        self::assertNull((new EndpointResolver())->resolve(new EndpointContext(
            'https://mta-sts.example.com',
            'GET',
            self::PATH,
        )));
        self::assertSame(Route::MtaSts, Route::match(self::PATH));

        $this->expectException(InvalidArgumentException::class);
        Endpoint::redirect(Route::MtaSts, '/policy');
    }

    public function testProfilesPreserveStructuralValidation(): void
    {
        $standard = Standard::MtaSts;
        $defaults = ['policy_mode' => 'enforce', 'max_age' => 0, 'mx' => ['mx.example.com']];
        $invalid = [
            ['policy_mode' => 'Enforce'],
            ['max_age' => -1],
            ['max_age' => 31557601],
            ['max_age' => '0'],
            ['mx' => []],
            ['mx' => ['m*.example.com']],
            ['mx' => ['bücher.example.com']],
            ['mx' => ['127.0.0.1']],
            ['mx' => ["mx.example.com\r\nmode: none"]],
            ['private_key' => 'unexpected'],
        ];
        foreach (ValidationProfile::cases() as $profile) {
            foreach ($invalid as $fields) {
                self::assertFalse($standard->validate($standard->provide($fields + $defaults), profile: $profile)
                    ->isValid());
            }
        }
    }
}
