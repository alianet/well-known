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

final class ReputeTemplateTest extends TestCase
{
    private const string FIRST = 'https://{service}/{application}/{subject}{?assertion}';
    private const string SECOND = 'http://{service}:8080{/application,subject}{?a.b:12,c*,%41}';
    private const string PATH = '/.well-known/repute-template';

    public function testPublication(): void
    {
        $body = self::FIRST . "\r\n" . self::SECOND;
        $config = Configuration::fromArray(['endpoints' => ['repute-template' => [
            'enabled' => true, 'templates' => [self::FIRST, self::SECOND],
        ]]]);
        $document = $config->documents['repute-template'];
        foreach (ValidationProfile::cases() as $profile) {
            $origin = $profile === ValidationProfile::Strict ? 'https://example.com' : 'http://web:8080';
            $plan = PublicationPlan::fromConfiguration($config, $origin, profile: $profile);
            self::assertSame($body, $plan->files['.well-known/repute-template']->body);
            $request = new EndpointContext($origin, 'GET', self::PATH);
            self::assertNull((new EndpointResolver())->resolve($request));
            $resolver = new EndpointResolver([$origin => [Endpoint::discovery($document, $origin, $profile)]]);
            $get = $resolver->resolve($request);
            self::assertSame($body, $get?->body);
            self::assertSame(['text/plain; charset=utf-8'], $get->headers['Content-Type']);
            $head = new EndpointContext($origin, 'HEAD', self::PATH);
            self::assertSame('', $resolver->resolve($head)?->body);
            self::assertSame(405, $resolver->resolve(new EndpointContext($origin, 'POST', self::PATH))?->statusCode);
            self::assertNull($resolver->resolve(new EndpointContext('https://other.example', 'GET', self::PATH)));
            self::assertSame(['public, max-age=86400'], $get->headers['Cache-Control']);
        }
    }

    public function testInvalidTemplates(): void
    {
        $base = 'http://{service}/{application}/{subject}';
        $standard = Standard::ReputeTemplate;
        foreach ([
            [], ['templates' => []], ['templates' => 'bad'], ['templates' => [self::FIRST, 'http://{service}/{subject}']],
            ['templates' => ['http://{service}:65536/{application}/{subject}']],
            ['templates' => ['http://{service}/literal/{subject}']],
            ['templates' => ['http://{service}/{application}/{%73ubject}']],
            ['templates' => ['https://example.com/{application}/{subject}']],
            ['templates' => ['http://{service}.example/{application}/{subject}']],
            ['templates' => ['http://{service}@example.com/{application}/{subject}']],
            ['templates' => ['http://{service}/{application}/{Subject}']],
            ['templates' => ['http://{service}/{application}/{subject']],
            ['templates' => ['http://{service}/{application}/literal{#subject}']],
            ...array_map(static fn(string $suffix): array => ['templates' => [$base . $suffix]], [
                '}', '{}', '{x..y}', '{!x}', '{?x,}', '{x:0}', '{x:10000}', '{x**}', '%xy', ' ', '#',
                "\r\n", "\x00", "\x7f", '-----BEGIN%20PRIVATE%20KEY-----',
            ]),
        ] as $fields) {
            foreach (ValidationProfile::cases() as $profile) {
                $result = $standard->validate($standard->provide($fields), profile: $profile);
                self::assertFalse($result->isValid());
                self::assertStringNotContainsString('PRIVATE', $result->issues[0]->message);
            }
        }
    }

    public function testSizeLimit(): void
    {
        $standard = Standard::ReputeTemplate;
        $template = str_pad("http://{service}/a'b%20{application}/{subject}/", 262144, 'a');
        self::assertSame($template, $standard->render($standard->provide(['templates' => [$template]]))->body);
        self::assertFalse($standard->validate($standard->provide(['templates' => [$template . 'a']]))->isValid());
    }
}
