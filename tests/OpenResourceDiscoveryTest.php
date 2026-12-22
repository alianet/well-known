<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Endpoint;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResolver;
use PHPUnit\Framework\TestCase;

final class OpenResourceDiscoveryTest extends TestCase
{
    public function testPublication(): void
    {
        $origin = 'https://example.com:8443';
        $path = '/.well-known/open-resource-discovery';
        $request = new EndpointContext($origin, 'GET', $path);
        self::assertNull((new EndpointResolver())->resolve($request));
        $fields = ['openResourceDiscoveryV1' => ['documents' => [
            ['url' => '/ord/apis.json', 'accessStrategies' => [['type' => 'open']]],
            ['url' => '../events', 'perspective' => 'system-type', 'accessStrategies' => [
                ['type' => 'basic-auth'], ['type' => 'example.org:oauth:v2'],
                ['type' => 'custom', 'customType' => 'example:auth:v1', 'customDescription' => 'Contact support.'],
            ]],
        ]]];
        $document = Standard::OpenResourceDiscovery->provide($fields);
        $resolver = new EndpointResolver([$origin => [Endpoint::discovery($document, $origin)]]);
        $response = $resolver->resolve($request);
        self::assertNotNull($response);
        self::assertSame(200, $response->statusCode);
        self::assertSame(['application/json; charset=utf-8'], $response->headers['Content-Type']);
        self::assertSame(['no-store'], $response->headers['Cache-Control']);
        self::assertSame(json_encode($fields, \JSON_UNESCAPED_SLASHES) . "\n", $response->body);
        self::assertSame('', $resolver->resolve(new EndpointContext($origin, 'HEAD', $path))?->body);
        foreach (['POST', 'OPTIONS'] as $method) {
            self::assertSame(405, $resolver->resolve(new EndpointContext($origin, $method, $path))?->statusCode);
        }
        foreach (['https://example.com', 'https://other.example.com:8443'] as $other) {
            self::assertNull($resolver->resolve(new EndpointContext($other, 'GET', $path)));
        }
    }

    public function testBaseUrl(): void
    {
        $standard = Standard::OpenResourceDiscovery;
        $fields = self::config('/apis');
        foreach (ValidationProfile::cases() as $profile) {
            foreach (['https://example.com:8443/v1', 'http://web:8080', 'http://[::1]:8080'] as $base) {
                $document = $standard->provide(['baseUrl' => $base] + $fields);
                $valid = $profile !== ValidationProfile::Strict || str_contains($base, '.');
                self::assertSame($valid, $standard->validate($document, profile: $profile)->isValid());
            }
        }
        $absolute = $standard->provide(self::config('https://docs.example.com/apis'));
        self::assertTrue($standard->validate($absolute)->isValid());
    }

    public function testInvalidConfiguration(): void
    {
        $invalid = [
            [], ['openResourceDiscoveryV2' => ['documents' => []]],
            ['openResourceDiscoveryV1' => ['documents' => []]],
            ['openResourceDiscoveryV1' => ['documents' => [['url' => '/apis']]]],
            ['openResourceDiscoveryV1' => ['documents' => [['accessStrategies' => [['type' => 'open']]]]]],
            ['openResourceDiscoveryV1' => ['documents' => [['url' => '/apis', 'accessStrategies' => []]]]],
            self::config('/apis', ['type' => 'custom']),
            self::config('/apis', ['type' => 'custom', 'customType' => 'invalid']),
            self::config('/apis', ['type' => 'open', 'customType' => 'example:auth:v1']),
            self::config('/apis', ['type' => 'custom', 'customType' => 'example:auth:v1', 'customDescription' => '-----BEGIN PRIVATE KEY-----']),
            self::config('/apis', ['type' => 'basic-auth', 'password' => 'hidden']),
            self::config('/apis', ['type' => 'unknown']),
        ];
        foreach (['/relative', 'https://example.com/', 'https://user:hidden@example.com', 'https://example.com/?x'] as $base) {
            $invalid[] = ['baseUrl' => $base] + self::config('/apis');
        }
        foreach (['', '/%0a', "bad\n", '//evil.example', 'file:///a', 'https://a:hidden@example.com', '/?token=hidden', '#part'] as $url) {
            $invalid[] = self::config($url);
        }
        $standard = Standard::OpenResourceDiscovery;
        foreach ($invalid as $fields) {
            foreach (ValidationProfile::cases() as $profile) {
                $result = $standard->validate($standard->provide($fields), profile: $profile);
                self::assertFalse($result->isValid());
                self::assertStringNotContainsString('hidden', $result->issues[0]->message);
                self::assertStringNotContainsString('PRIVATE', $result->issues[0]->message);
            }
        }
    }

    public function testSizeLimit(): void
    {
        $standard = Standard::OpenResourceDiscovery;
        $size = \strlen($standard->render($standard->provide(self::config('/')))->body);
        $url = '/' . str_repeat('a', 262144 - $size);
        self::assertSame(262144, \strlen($standard->render($standard->provide(self::config($url)))->body));
        $large = $standard->provide(self::config($url . 'a'));
        self::assertSame('document_too_large', $standard->validate($large)->issues[0]->code);
    }

    /**
     * @param array<string, string> $strategy
     * @return array<string, mixed>
     */
    private static function config(string $url, array $strategy = ['type' => 'open']): array
    {
        return ['openResourceDiscoveryV1' => ['documents' => [['url' => $url, 'accessStrategies' => [$strategy]]]]];
    }
}
