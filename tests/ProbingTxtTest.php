<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\Configuration;
use Alianet\WellKnown\Document\InvalidDocument;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Endpoint;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResolver;
use Alianet\WellKnown\StaticPublishing\PublicationPlan;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class ProbingTxtTest extends TestCase
{
    private const array FIELDS = ['contact' => ['mailto:lab@example.com'], 'expires' => '2030-01-01T00:00:00z'];
    private const string PATH = '/.well-known/probing.txt';

    public function testPublicationAndExpiry(): void
    {
        $expiry = new DateTimeImmutable(self::FIELDS['expires']);
        $now = $expiry->modify('-1 second');
        foreach (ValidationProfile::cases() as $profile) {
            $origin = $profile === ValidationProfile::Strict ? 'https://example.com' : 'http://web:8080';
            $url = $origin . self::PATH;
            $config = Configuration::fromArray(['endpoints' => ['probing.txt' => self::FIELDS + [
                'enabled' => true, 'canonical' => [$url], 'preferred_languages' => ['en', 'pl'],
                'description' => 'Łódź IPv6',
            ]]]);
            $document = $config->documents['probing.txt'];
            $plan = PublicationPlan::fromConfiguration($config, $origin, $now, profile: $profile);
            $body = "Contact: mailto:lab@example.com\nExpires: 2030-01-01T00:00:00z\n"
                . "Canonical: $url\nPreferred-Languages: en, pl\nDescription: Łódź IPv6\n";
            self::assertSame($body, $plan->files['.well-known/probing.txt']->body);
            $request = new EndpointContext($origin, 'GET', self::PATH);
            self::assertNull((new EndpointResolver())->resolve($request));
            $resolver = new EndpointResolver([$origin => [Endpoint::discovery($document, $origin, $profile, $now)]]);
            $get = $resolver->resolve($request, $now);
            self::assertSame($body, $get?->body);
            self::assertSame(['text/plain; charset=utf-8'], $get->headers['Content-Type']);
            $head = new EndpointContext($origin, 'HEAD', self::PATH);
            self::assertSame('', $resolver->resolve($head, $now)?->body);
            self::assertSame(405, $resolver->resolve(new EndpointContext($origin, 'POST', self::PATH), $now)?->statusCode);
            self::assertNull($resolver->resolve(new EndpointContext('https://other.example', 'GET', self::PATH), $now));
            foreach ([$request, $head] as $context) {
                $expired = $resolver->resolve($context, $expiry);
                self::assertSame(503, $expired?->statusCode);
                self::assertSame('', $expired->body);
            }
            $cold = new EndpointResolver([$origin => [Endpoint::discovery($document, $origin, $profile, $expiry)]]);
            self::assertSame(503, $cold->resolve($request, $expiry)?->statusCode);
        }
    }

    public function testCanonicalBinding(): void
    {
        $document = Standard::Probing->provide(self::FIELDS + ['canonical' => ['https://other.example' . self::PATH]]);
        $this->expectException(InvalidDocument::class);
        Standard::Probing->publicationPath($document, 'https://example.com');
    }

    public function testInvalidFields(): void
    {
        foreach ([
            ['expires' => self::FIELDS['expires']], ['contact' => self::FIELDS['contact']],
            ['expires' => '2020-01-01T00:00:00Z'] + self::FIELDS, ['contact' => []] + self::FIELDS,
            ['contact' => ['http://example.com']] + self::FIELDS, self::FIELDS + ['policy' => ['https://example.com']],
            self::FIELDS + ['preferred_languages' => ['!']], self::FIELDS + ['description' => "x\r\nContact: y"],
            self::FIELDS + ['description' => "x\0"], self::FIELDS + ['description' => "x\u{2028}y"],
            self::FIELDS + ['description' => ' '], self::FIELDS + ['description' => '-----BEGIN PRIVATE KEY-----'],
        ] as $fields) {
            foreach (ValidationProfile::cases() as $profile) {
                $result = Standard::Probing->validate(Standard::Probing->provide($fields), new DateTimeImmutable('2029-12-01'), $profile);
                self::assertFalse($result->isValid());
                self::assertStringNotContainsString('PRIVATE KEY', $result->issues[0]->message);
            }
        }
    }

    public function testSizeLimit(): void
    {
        $now = new DateTimeImmutable('2029-12-01');
        $standard = Standard::Probing;
        $short = $standard->render($standard->provide(self::FIELDS), $now)->body;
        $text = str_repeat('a', 262144 - \strlen($short . "Description: \n"));
        $document = $standard->provide(self::FIELDS + ['description' => $text]);
        self::assertSame(262144, \strlen($standard->render($document, $now)->body));
        $tooLarge = $standard->provide(self::FIELDS + ['description' => $text . 'a']);
        self::assertFalse($standard->validate($tooLarge, $now)->isValid());
    }
}
