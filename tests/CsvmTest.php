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

final class CsvmTest extends TestCase
{
    private const string FIRST = '{+url}-metadata.json';
    private const string SECOND = 'csv-metadata.json';
    private const string PATH = '/.well-known/csvm';

    public function testPublication(): void
    {
        $disabled = Configuration::fromArray(['endpoints' => ['csvm' => ['templates' => [self::FIRST]]]]);
        self::assertSame([], $disabled->documents);
        $body = self::FIRST . "\n" . self::SECOND;
        $config = Configuration::fromArray(['endpoints' => ['csvm' => [
            'enabled' => true, 'templates' => [self::FIRST, self::SECOND],
        ]]]);
        $document = $config->documents['csvm'];
        foreach (ValidationProfile::cases() as $profile) {
            $origin = $profile === ValidationProfile::Strict ? 'https://example.com' : 'http://web:8080';
            $plan = PublicationPlan::fromConfiguration($config, $origin, profile: $profile);
            self::assertSame($body, $plan->files['.well-known/csvm']->body);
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

    public function testExampleFiveAndExpressions(): void
    {
        $templates = ['{+url}.json', 'csvm.json', '/csvm?file={url}', '/données{?url:42,x.y*}{#url}', 'csvm.json'];
        $document = Standard::Csvm->provide(['templates' => $templates]);
        self::assertSame(implode("\n", $templates), Standard::Csvm->render($document)->body);
    }

    public function testInvalidTemplates(): void
    {
        $standard = Standard::Csvm;
        foreach ([
            [], ['templates' => []], ['templates' => 'bad'], ['templates' => [42]],
            ['templates' => [self::FIRST], 'extra' => true],
            ...array_map(static fn(string $line): array => ['templates' => [self::FIRST, $line]], [
                '', 'bad path', 'a\\b', 'a|b', '<url>', 'a^b', '{+url', 'url}', '{}', '{x..y}', '{!url}', '{?url,}', '{url:0}', '{url:10000}',
                '{url**}', '%xy', "a\nb", "a\r", "a\r\nb", "\x00", "\x7f", "a\u{2028}b", 'https://user:pass@example.com/',
                '-----BEGIN PRIVATE KEY-----', '-----BEGIN%20PRIVATE%20KEY-----',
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
        $standard = Standard::Csvm;
        $template = str_pad("/a'b%20{url}/", 262144, 'a');
        self::assertSame($template, $standard->render($standard->provide(['templates' => [$template]]))->body);
        self::assertFalse($standard->validate($standard->provide(['templates' => [$template . 'a']]))->isValid());
    }
}
