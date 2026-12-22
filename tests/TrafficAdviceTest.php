<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\PublicationPolicy;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Endpoint;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResolver;
use Alianet\WellKnown\Http\Origin;
use PHPUnit\Framework\TestCase;

final class TrafficAdviceTest extends TestCase
{
    public function testPublication(): void
    {
        $origin = 'https://example.com:8443';
        $path = '/.well-known/traffic-advice';
        $request = new EndpointContext($origin, 'GET', $path);
        self::assertNull((new EndpointResolver())->resolve($request));
        $entries = [
            ['user_agent' => '*', 'disallow' => true],
            ['user_agent' => 'prefetch-proxy', 'fraction' => 0.25],
            ['user_agent' => 'Proxy', 'disallow' => false, 'fraction' => 0],
            ['user_agent' => 'proxy', 'fraction' => 1],
            ['user_agent' => 'Other'],
        ];
        $document = Standard::TrafficAdvice->provide(['entries' => $entries]);
        $resolver = new EndpointResolver([$origin => [Endpoint::discovery($document, $origin)]]);
        $response = $resolver->resolve($request);
        self::assertNotNull($response);
        self::assertSame(200, $response->statusCode);
        self::assertSame(['application/trafficadvice+json'], $response->headers['Content-Type']);
        self::assertSame(['public, max-age=1800'], $response->headers['Cache-Control']);
        self::assertSame(json_encode($entries) . "\n", $response->body);
        self::assertSame('', $resolver->resolve(new EndpointContext($origin, 'HEAD', $path))?->body);
        foreach (['POST', 'OPTIONS'] as $method) {
            self::assertSame(405, $resolver->resolve(new EndpointContext($origin, $method, $path))?->statusCode);
        }
        foreach (['https://example.com', 'https://other.example.com:8443'] as $other) {
            self::assertNull($resolver->resolve(new EndpointContext($other, 'GET', $path)));
        }
    }

    public function testTrustworthyHttpOrigins(): void
    {
        $hosts = [
            'app.localhost' => true, '127.1.2.3' => true, '[0:0:0:0:0:0:0:1]' => true,
            '127.example.org' => false, 'localhost.example.org' => false, '[::2]' => false,
        ];
        foreach ($hosts as $host => $trusted) {
            $origin = Origin::fromString("http://$host:8080");
            $issue = PublicationPolicy::issue(Standard::TrafficAdvice, $origin, ValidationProfile::Strict);
            self::assertSame($trusted, $issue === null, $host);
        }
    }

    public function testInvalidAdvice(): void
    {
        $agent = ['user_agent' => '*'];
        $invalid = [
            [], $agent, [null], [[]], [['fraction' => 0]], [['user_agent' => 1]], [['user_agent' => ' ']],
            [['user_agent' => "bad\n"]], [['user_agent' => '-----BEGIN PRIVATE KEY-----']],
            [$agent + ['secret' => 'hidden']], [$agent + ['disallow' => 1]],
            [$agent + ['disallow' => true, 'fraction' => 0.5]], [$agent, $agent + ['fraction' => 0]],
        ];
        foreach ([-0.001, 1.001, '0.5', true, null, \NAN, \INF] as $fraction) {
            $invalid[] = [$agent + ['fraction' => $fraction]];
        }
        $standard = Standard::TrafficAdvice;
        foreach ($invalid as $entries) {
            foreach (ValidationProfile::cases() as $profile) {
                $result = $standard->validate($standard->provide(['entries' => $entries]), profile: $profile);
                self::assertFalse($result->isValid());
                self::assertStringNotContainsString('hidden', $result->issues[0]->message);
                self::assertStringNotContainsString('PRIVATE', $result->issues[0]->message);
            }
        }
    }

    public function testSizeLimit(): void
    {
        $standard = Standard::TrafficAdvice;
        $agent = str_repeat('a', 262144 - \strlen('[{"user_agent":""}]') - 1);
        $document = $standard->provide(['entries' => [['user_agent' => $agent]]]);
        self::assertSame(262144, \strlen($standard->render($document)->body));
        $large = $standard->provide(['entries' => [['user_agent' => $agent . 'a']]]);
        self::assertSame('document_too_large', $standard->validate($large)->issues[0]->code);
    }
}
