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

final class MudTest extends TestCase
{
    public function testFileAndPolicyPreserveBytesAndType(): void
    {
        $origin = 'https://example.com:8443';
        $path = '/.well-known/mud';
        $request = new EndpointContext($origin, 'GET', $path);
        self::assertNull((new EndpointResolver())->resolve($request));
        $body = "{\r\n  \"device\": [{\"note\":\"a:b\\\"c\"}]\r\n}\n";
        foreach (['application/mud+json', 'application/json'] as $type) {
            $config = Configuration::fromArray(['endpoints' => [
                'mud' => ['enabled' => true, 'mediaType' => $type, 'content' => $body],
            ]]);
            $document = $config->documents['mud'];
            $result = Standard::Mud->validate($document);
            self::assertTrue($result->isValid());
            self::assertSame(['deprecated_registration'], array_column($result->issues, 'code'));
            $plan = PublicationPlan::fromConfiguration($config, $origin);
            self::assertSame($type, $plan->responsePolicies['.well-known/mud']->mediaType);
            self::assertSame($body, $plan->files['.well-known/mud']->body);
            $resolver = new EndpointResolver([$origin => [Endpoint::discovery($document, $origin)]]);
            $get = $resolver->resolve($request);
            self::assertNotNull($get);
            self::assertSame($body, $get->body);
            self::assertSame([$type], $get->headers['Content-Type']);
            self::assertNull($resolver->resolve(new EndpointContext('https://example.com', 'GET', $path)));
            self::assertNull($resolver->resolve(new EndpointContext($origin, 'GET', $path . '/v1')));
        }
    }

    public function testFileChecksInEveryProfile(): void
    {
        $type = ['mediaType' => 'application/mud+json'];
        $limit = '{}' . str_repeat(' ', 262142);
        foreach (ValidationProfile::cases() as $profile) {
            $valid = Standard::Mud->provide($type + ['content' => $limit]);
            self::assertTrue(Standard::Mud->validate($valid, profile: $profile)->isValid());
            foreach ([
                $type, ['content' => '{}'], ['mediaType' => 'text/html', 'content' => '{}'],
                ['mediaType' => "application/json\r\n", 'content' => '{}'],
                $type + ['content' => $limit . ' '], $type + ['content' => '[]'],
                $type + ['content' => "{\x00}"], $type + ['content' => '{"x":"\\u007f"}'],
                $type + ['content' => '{"x":"-----BEGIN RSA PRIVATE KEY-----"}'],
                $type + ['content' => '{"x":"-----BEGIN PR\\u0049VATE KEY-----"}'],
                $type + ['content' => '{"x":"-----BEGIN PR\u0049VATE KEY-----","\u0078":true}'],
                $type + ['content' => '{"key":{"kty":"RSA","d":"sensitive"}}'],
            ] as $fields) {
                $result = Standard::Mud->validate(Standard::Mud->provide($fields), profile: $profile);
                self::assertFalse($result->isValid());
                self::assertStringNotContainsString('PRIVATE KEY', $result->issues[0]->message);
                self::assertStringNotContainsString('sensitive', $result->issues[0]->message);
            }
        }
    }
}
