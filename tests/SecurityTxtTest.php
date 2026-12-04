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
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SecurityTxtTest extends TestCase
{
    private const string PATH = '/.well-known/security.txt';
    private const array FIELDS = [
        'contact' => ['mailto:security%2Bteam@example.com', 'tel:+1-201-555-0123', 'https://example.com/report'],
        'expires' => '2099-06-01T00:00:00Z',
    ];

    /** @return iterable<string, array{string, ?string, bool, ValidationProfile}> */
    public static function origins(): iterable
    {
        $origins = [
            'https://example.com' => ['https://example.com', true],
            'https://EXAMPLE.com:443' => ['https://example.com', true],
            'https://example.com:8443' => ['https://example.com:8443', true],
            'https://localhost' => ['https://localhost', true],
            'https://app.test' => ['https://app.test', true],
            'https://web:8443' => ['https://web:8443', true],
            'https://127.0.0.1:8443' => ['https://127.0.0.1:8443', true],
            'https://[::1]:443' => ['https://[::1]', true],
            'http://example.com' => ['http://example.com', false],
            'http://localhost:80' => ['http://localhost', false],
            'http://app.test' => ['http://app.test', false],
            'http://web:8080' => ['http://web:8080', false],
            'http://127.0.0.1:8080' => ['http://127.0.0.1:8080', false],
            'http://[::1]:8080' => ['http://[::1]:8080', false],
            'https://user@example.com' => [null, false],
            'https://example.com/' => [null, false],
            'https://example.com?query' => [null, false],
            'https://example.com#fragment' => [null, false],
            'https://example.com:0' => [null, false],
            'https://example.com:65536' => [null, false],
            'https://example..com' => [null, false],
            'https://[::1' => [null, false],
            'ftp://example.com' => [null, false],
        ];

        foreach ($origins as $origin => [$canonical, $https]) {
            foreach (ValidationProfile::cases() as $profile) {
                yield "$origin $profile->value" => [$origin, $canonical, $https, $profile];
            }
        }
    }

    #[DataProvider('origins')]
    public function testStaticAndDynamicPublication(
        string $origin,
        ?string $canonical,
        bool $https,
        ValidationProfile $profile,
    ): void {
        $standard = Standard::Security;
        $accepted = $canonical !== null && ($https || $profile !== ValidationProfile::Strict);
        $fields = $accepted ? self::FIELDS + ['canonical' => [$origin . self::PATH]] : self::FIELDS;
        $configuration = Configuration::fromArray(['endpoints' => ['security.txt' => ['enabled' => true] + $fields]]);
        $document = $configuration->documents['security.txt'];

        self::assertSame($canonical, Origin::tryFromString($origin)?->canonical());
        if ($canonical !== null) {
            $issue = $standard->publicationOriginIssue($origin, $profile);
            self::assertSame($https ? null : ($accepted ? Severity::Warning : Severity::Error), $issue?->severity);
        }
        if (!$accepted) {
            foreach ([
                fn() => PublicationPlan::fromConfiguration($configuration, $origin, profile: $profile),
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

        $plan = PublicationPlan::fromConfiguration($configuration, $origin, profile: $profile);
        self::assertSame(['.well-known/security.txt'], array_keys($plan->files));
        $file = $plan->files['.well-known/security.txt'];
        $resolver = new EndpointResolver([$origin => [Endpoint::discovery($document, $origin, $profile)]]);
        $get = $resolver->resolve(new EndpointContext($canonical, 'GET', self::PATH));
        self::assertSame(200, $get?->statusCode);
        self::assertSame($file->body, $get->body);
        self::assertSame([
            'Content-Type' => ['text/plain; charset=utf-8'],
            'Cache-Control' => ['no-store'],
        ], $get->headers);
        self::assertSame('text/plain; charset=utf-8', $file->mediaType);
        self::assertSame(
            "Contact: mailto:security%2Bteam@example.com\nContact: tel:+1-201-555-0123\n"
            . "Contact: https://example.com/report\nExpires: 2099-06-01T00:00:00Z\nCanonical: $origin" . self::PATH . "\n",
            $file->body,
        );
        $head = $resolver->resolve(new EndpointContext($canonical, 'HEAD', self::PATH));
        self::assertSame(200, $head?->statusCode);
        self::assertSame($get->headers, $head->headers);
        self::assertSame('', $head->body);
        self::assertSame(405, $resolver->resolve(new EndpointContext($canonical, 'POST', self::PATH))?->statusCode);
        self::assertNull($resolver->resolve(new EndpointContext($canonical, 'GET', '/security.txt')));
        self::assertNull($resolver->resolve(new EndpointContext($canonical, 'GET', '/.well-known/Security.txt')));
        self::assertNull($resolver->resolve(new EndpointContext('https://other.example.com', 'GET', self::PATH)));
        $parsed = Origin::fromString($canonical);
        $port = $parsed->port === 8444 ? 8445 : 8444;
        $otherPort = "$parsed->scheme://$parsed->host:$port";
        self::assertNull($resolver->resolve(new EndpointContext($otherPort, 'GET', self::PATH)));
    }

    #[DataProvider('lifecycleProfiles')]
    public function testResolverAndStaticPlanRespectExpiry(ValidationProfile $profile, string $origin): void
    {
        $expiry = new DateTimeImmutable('2027-01-02T00:00:00.123400Z');
        $before = $expiry->modify('-1 microsecond');
        $after = $expiry->modify('+1 microsecond');
        $fields = ['expires' => '2027-01-02t01:00:00.1234+01:00'] + self::FIELDS;
        $configuration = Configuration::fromArray(['endpoints' => ['security.txt' => ['enabled' => true] + $fields]]);
        $document = $configuration->documents['security.txt'];
        $standard = Standard::Security;
        $refreshed = $standard->provide(['expires' => '2027-02-02T00:00:00Z'] + $fields);
        $other = 'https://other.example.com';

        $resolver = new EndpointResolver([
            $origin => [Endpoint::discovery($document, $origin, $profile, $before)],
            $other => [Endpoint::discovery($refreshed, $other, $profile, $before)],
        ]);
        $request = new EndpointContext($origin, 'GET', self::PATH);
        $plan = PublicationPlan::fromConfiguration($configuration, $origin, $before, profile: $profile);
        $response = $resolver->resolve($request, $before);
        self::assertSame(200, $response?->statusCode);
        self::assertSame($plan->files['.well-known/security.txt']->body, $response->body);
        self::assertStringContainsString("Expires: 2027-01-02t01:00:00.1234+01:00\n", $response->body);

        foreach ([$expiry, $after] as $now) {
            self::assertSame('expired', $standard->validate($document, $now, $profile)->issues[0]->code);
            foreach (['GET', 'HEAD'] as $method) {
                $expired = $resolver->resolve(new EndpointContext($origin, $method, self::PATH), $now);
                self::assertSame(503, $expired?->statusCode);
                self::assertSame('', $expired->body);
                self::assertSame(['Cache-Control' => ['no-store']], $expired->headers);
            }
        }

        $cold = new EndpointResolver([$origin => [Endpoint::discovery($document, $origin, $profile, $after)]]);
        self::assertSame(503, $cold->resolve($request, $after)?->statusCode);
        $reloaded = new EndpointResolver([$origin => [Endpoint::discovery($refreshed, $origin, $profile, $after)]]);
        self::assertSame($standard->render($refreshed, $after, $profile)->body, $reloaded->resolve($request, $after)?->body);
        self::assertSame(405, $resolver->resolve(new EndpointContext($origin, 'POST', self::PATH), $after)?->statusCode);
        self::assertSame(200, $resolver->resolve(new EndpointContext($other, 'GET', self::PATH), $after)?->statusCode);

        $this->expectException(InvalidDocument::class);
        $this->expectExceptionMessage('The disclosure document has expired.');
        PublicationPlan::fromConfiguration($configuration, $origin, $expiry, profile: $profile);
    }

    /** @return iterable<array{ValidationProfile, string}> */
    public static function lifecycleProfiles(): iterable
    {
        yield [ValidationProfile::Strict, 'https://example.com'];
        yield [ValidationProfile::Development, 'http://localhost:8085'];
        yield [ValidationProfile::Testing, 'http://localhost:8085'];
    }

    public function testMalformedExpiryIsStillAConfigurationError(): void
    {
        $document = Standard::Security->provide(['expires' => '2027-02-30T00:00:00Z'] + self::FIELDS);
        $this->expectException(InvalidDocument::class);
        $this->expectExceptionMessage('Invalid calendar date or time.');
        Endpoint::discovery($document, 'https://example.com', now: new DateTimeImmutable('2027-03-01T00:00:00Z'));
    }

    public function testEquivalentOriginsDoNotReplaceExactCanonicalUri(): void
    {
        foreach (ValidationProfile::cases() as $profile) {
            $origin = $profile === ValidationProfile::Strict ? 'https://localhost' : 'http://localhost';
            $port = $profile === ValidationProfile::Strict ? 443 : 80;
            $fields = self::FIELDS + ['canonical' => ["$origin:$port" . self::PATH]];
            $configuration = Configuration::fromArray([
                'endpoints' => ['security.txt' => ['enabled' => true] + $fields],
            ]);
            $document = $configuration->documents['security.txt'];
            foreach ([
                fn() => PublicationPlan::fromConfiguration($configuration, $origin, profile: $profile),
                fn() => Endpoint::discovery($document, $origin, $profile),
            ] as $publish) {
                try {
                    $publish();
                    self::fail('Expected exact Canonical URI mismatch.');
                } catch (InvalidDocument $exception) {
                    self::assertSame('origin_mismatch', $exception->issue->code);
                    self::assertSame('canonical', $exception->issue->path);
                }
            }
        }
    }

    public function testPreviewOnlyRelaxesCanonicalTransport(): void
    {
        $standard = Standard::Security;
        $document = $standard->provide(self::FIELDS + ['canonical' => ['http://web:8080' . self::PATH]]);
        $now = new DateTimeImmutable('2099-01-01');
        foreach (ValidationProfile::cases() as $profile) {
            $result = $standard->validate($document, $now, $profile);
            $strict = $profile === ValidationProfile::Strict;
            self::assertSame(!$strict, $result->isValid());
            self::assertSame($strict ? 'invalid_uri' : 'non_https_canonical', $result->issues[0]->code);

            foreach ([
                'http://web:8080/report', 'mailto:a%0d%0ab@example.com', 'mailto:a@example.com?subject=report',
                'mailto:a%ZZ@example.com', 'tel:1234', 'tel:+---', "tel:+123\nPolicy: fake",
            ] as $contact) {
                $invalid = $standard->provide(['contact' => [$contact]] + self::FIELDS);
                self::assertFalse($standard->validate($invalid, profile: $profile)->isValid());
            }
        }
    }

    public function testDisabledDefaultAndNoRedirectMode(): void
    {
        self::assertSame([], Configuration::fromArray(['endpoints' => ['security.txt' => []]])->documents);
        self::assertNull((new EndpointResolver())->resolve(new EndpointContext(
            'https://example.com',
            'GET',
            self::PATH,
        )));

        $this->expectException(InvalidArgumentException::class);
        Endpoint::redirect(Route::Security, '/security.txt');
    }
}
