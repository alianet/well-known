<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\Configuration;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Endpoint;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResolver;
use Alianet\WellKnown\StaticPublishing\PublicationPlan;
use PHPUnit\Framework\TestCase;

final class IcDomainsTest extends TestCase
{
    private const string FIRST = 'app.example.com';
    private const string SECOND = 'www.example.com';
    private const string PATH = '/.well-known/ic-domains';

    public function testPublication(): void
    {
        $disabled = Configuration::fromArray(['endpoints' => ['ic-domains' => ['domains' => [self::FIRST]]]]);
        self::assertSame([], $disabled->documents);
        $body = self::FIRST . "\n" . self::SECOND . "\n";
        $config = Configuration::fromArray(['endpoints' => ['ic-domains' => [
            'enabled' => true, 'domains' => [self::FIRST, self::SECOND],
        ]]]);
        $document = $config->documents['ic-domains'];
        foreach (ValidationProfile::cases() as $profile) {
            $origin = $profile === ValidationProfile::Strict ? 'https://example.com' : 'http://web:8080';
            $plan = PublicationPlan::fromConfiguration($config, $origin, profile: $profile);
            self::assertSame($body, $plan->files['.well-known/ic-domains']->body);
            $request = new EndpointContext($origin, 'GET', self::PATH);
            self::assertNull((new EndpointResolver())->resolve($request));
            $resolver = new EndpointResolver([$origin => [Endpoint::discovery($document, $origin, $profile)]]);
            $get = $resolver->resolve($request);
            self::assertSame(200, $get?->statusCode);
            self::assertSame($body, $get->body);
            self::assertSame(['text/plain; charset=utf-8'], $get->headers['Content-Type']);
            $head = new EndpointContext($origin, 'HEAD', self::PATH);
            $response = $resolver->resolve($head);
            self::assertSame(200, $response?->statusCode);
            self::assertSame('', $response->body);
            self::assertNull($resolver->resolve(new EndpointContext($origin, 'GET', self::PATH . '/extra')));
            self::assertNull($resolver->resolve(new EndpointContext('https://example.com:8443', 'GET', self::PATH)));
            self::assertSame(405, $resolver->resolve(new EndpointContext($origin, 'POST', self::PATH))?->statusCode);
            self::assertNull($resolver->resolve(new EndpointContext('https://other.example', 'GET', self::PATH)));
            self::assertSame(['no-store'], $get->headers['Cache-Control']);
        }
    }

    public function testAsciiNamesAndLength(): void
    {
        $standard = Standard::IcDomains;
        $max = str_repeat(str_repeat('a', 63) . '.', 3) . str_repeat('b', 61);
        $document = $standard->provide(['domains' => ['XN--bcher-kva.example', $max]]);
        self::assertSame("xn--bcher-kva.example\n$max\n", $standard->render($document)->body);
        self::assertFalse($standard->validate($standard->provide(['domains' => [$max . 'b']]))->isValid());
    }

    public function testInvalidDomains(): void
    {
        $standard = Standard::IcDomains;
        foreach ([
            [], ['domains' => []], ['domains' => 'bad'], ['domains' => [42]],
            ['domains' => [self::FIRST], 'extra' => true],
            ...array_map(static fn(string $line): array => ['domains' => [self::FIRST, $line]], [
                '', self::FIRST, 'APP.example.com', 'https://example.com', 'example.com/path', 'example.com:443',
                '127.0.0.1', '::1', '[::1]', 'localhost', '*.example.com', 'example.com.', 'example..com',
                'bücher.example', '-a.example', 'a_.example', str_repeat('a', 64) . '.example',
                "a.example\nb.example", "a.example\r\n", "a.example\n", "a\0.example", ' a.example', 'a.example ',
                '-----BEGIN PRIVATE KEY-----', 'user:pass@example.com',
            ]),
        ] as $fields) {
            foreach (ValidationProfile::cases() as $profile) {
                $result = $standard->validate($standard->provide($fields), profile: $profile);
                self::assertFalse($result->isValid());
                self::assertStringNotContainsString('PRIVATE', $result->issues[0]->message);
            }
        }
    }

    public function testSizeLimitIncludesFinalLineFeed(): void
    {
        $domains = [];
        for ($i = 0; $i < 4096; ++$i) {
            $domains[] = str_pad((string) $i, 55, 'a') . '.example';
        }

        $standard = Standard::IcDomains;
        $body = $standard->render($standard->provide(['domains' => $domains]))->body;
        self::assertSame(262144, \strlen($body));
        $domains[0] .= 'a';
        self::assertFalse($standard->validate($standard->provide(['domains' => $domains]))->isValid());
    }
}
