<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Endpoint;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResolver;
use PHPUnit\Framework\TestCase;

final class TerraformTest extends TestCase
{
    private const array LOGIN = ['client' => 'terraform-cli', 'authz' => '../Auth%2fz', 'token' => '/token'];

    public function testDiscovery(): void
    {
        $standard = Standard::Terraform;
        $origin = 'https://example.com:8443';
        $request = new EndpointContext($origin, 'GET', '/.well-known/terraform.json');
        self::assertNull((new EndpointResolver())->resolve($request));
        foreach ([[], [
            'modules.v1' => './Modules/%2F/?a=b',
            'providers.v1' => 'https://Registry.example.com:65535/v1/',
            'custom-api.v12' => '//api.example.com/v12/',
            'login.v1' => self::LOGIN,
        ], ['login.v1' => self::LOGIN + ['grant_types' => ['authz_code'], 'ports' => [65535, 65535]]]] as $services) {
            $document = $standard->provide(['services' => $services]);
            $resolver = new EndpointResolver([$origin => [Endpoint::discovery($document, $origin)]]);
            $response = $resolver->resolve($request);
            self::assertNotNull($response);
            self::assertSame(['application/json'], $response->headers['Content-Type']);
            self::assertSame(['no-store'], $response->headers['Cache-Control']);
            self::assertSame(json_encode((object) $services, \JSON_UNESCAPED_SLASHES) . "\n", $response->body);
            self::assertNull($resolver->resolve(new EndpointContext('https://example.com', 'GET', $standard->path())));
        }
    }

    public function testInvalidServices(): void
    {
        $standard = Standard::Terraform;
        $invalid = [
            'bad', ['/list'], ['modules' => '/'], ['modules.1' => '/'], ['modules.v0' => '/'],
            ['modules.v01' => '/'], ['.v1' => '/'], ['modules.v1.2' => '/'], ['modules.v1' => []],
            ['login.v1' => '/login'], ['login.v1' => ['client' => 'cli']],
            ['login.v1' => ['authz' => '/a', 'token' => '/t']],
            ['login.v1' => ['client' => 'cli', 'authz' => '/a']],
            ['login.v1' => ['client' => 'cli', 'token' => '/t']],
        ];
        foreach ([
            ['grant_types' => ['password']], ['grant_types' => []], ['client_secret' => 'hidden'],
            ['client' => '-----BEGIN PRIVATE KEY-----'], ['client' => "bad\n"], ['authz' => '//hidden@host'],
            ['token' => 'https://host:65536'], ['ports' => [0, 100]], ['ports' => [1, 65536]],
            ['ports' => [100, 99]], ['ports' => [1]], ['ports' => [1, 2, 3]], ['ports' => ['1', 2]],
        ] as $override) {
            $invalid[] = ['login.v1' => $override + self::LOGIN];
        }
        foreach ([
            '', "bad\r", '/%0a', '/%xy', 'ftp://host', 'https://', 'https://user:hidden@host/path',
            '/api?access_token=hidden', '/api?%74oken=hidden', '/-----BEGIN%20PRIVATE%20KEY-----',
            '//user:hidden@host', 'https://host:0', 'https://host:65536', '///host', '/path#fragment',
        ] as $url) {
            $invalid[] = ['providers.v1' => $url];
        }
        foreach ($invalid as $services) {
            foreach (ValidationProfile::cases() as $profile) {
                $result = $standard->validate($standard->provide(['services' => $services]), profile: $profile);
                self::assertFalse($result->isValid());
                self::assertStringNotContainsString('hidden', $result->issues[0]->message);
                self::assertStringNotContainsString('PRIVATE', $result->issues[0]->message);
            }
        }
    }

    public function testLocalTransport(): void
    {
        $standard = Standard::Terraform;
        foreach (['localhost', 'web', '127.0.0.1', '[::1]'] as $host) {
            $document = $standard->provide(['services' => ['modules.v1' => "http://$host:8080/v1/"]]);
            foreach (ValidationProfile::cases() as $profile) {
                self::assertSame($profile !== ValidationProfile::Strict, $standard->validate($document, profile: $profile)->isValid());
            }
        }
    }

    public function testSizeLimit(): void
    {
        $standard = Standard::Terraform;
        $url = str_repeat('a', 262144 - \strlen('{"modules.v1":""}') - 1);
        $document = $standard->provide(['services' => ['modules.v1' => $url]]);
        self::assertSame(262144, \strlen($standard->render($document)->body));
        $large = $standard->provide(['services' => ['modules.v1' => $url . 'a']]);
        self::assertSame('document_too_large', $standard->validate($large)->issues[0]->code);
    }
}
