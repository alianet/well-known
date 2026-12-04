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
use Alianet\WellKnown\StaticPublishing\PublicationPlan;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AppleMerchantTest extends TestCase
{
    private const ID = 'apple-developer-merchantid-domain-association';
    private const PATH = '/.well-known/' . self::ID;
    private const ORIGIN = 'https://store.example.test';
    private const PROOF = "01abEF\r\n";

    public function testProofIsOptIn(): void
    {
        $config = Configuration::fromArray(['endpoints' => [self::ID => ['content' => self::PROOF]]]);

        self::assertSame([], PublicationPlan::fromConfiguration($config, self::ORIGIN)->files);
        self::assertNull((new EndpointResolver())->resolve(new EndpointContext(self::ORIGIN, 'GET', self::PATH)));
    }

    /** @return iterable<string, array{string, ValidationProfile}> */
    public static function publicationOrigins(): iterable
    {
        yield 'strict' => [self::ORIGIN, ValidationProfile::Strict];
        yield 'localhost' => ['http://localhost:8085', ValidationProfile::Development];
        yield 'IPv4' => ['http://127.0.0.1:8085', ValidationProfile::Development];
        yield 'IPv6' => ['http://[::1]:8085', ValidationProfile::Testing];
        yield 'Docker service' => ['http://web:8085', ValidationProfile::Development];
    }

    #[DataProvider('publicationOrigins')]
    public function testStaticAndHttpPublicationPreserveProof(string $origin, ValidationProfile $profile): void
    {
        $config = Configuration::fromArray(['endpoints' => [
            self::ID => ['enabled' => true, 'content' => self::PROOF],
        ]]);
        $plan = PublicationPlan::fromConfiguration($config, $origin, profile: $profile);
        $endpoint = Endpoint::discovery($config->documents[self::ID], $origin, $profile);
        $resolver = new EndpointResolver([$origin => [$endpoint]]);
        $get = $resolver->resolve(new EndpointContext($origin, 'GET', self::PATH));
        $head = $resolver->resolve(new EndpointContext($origin, 'HEAD', self::PATH));
        $post = $resolver->resolve(new EndpointContext($origin, 'POST', self::PATH));

        self::assertNotNull($get);
        self::assertNotNull($head);
        self::assertNotNull($post);
        self::assertSame(200, $get->statusCode);
        self::assertSame(self::PROOF, $get->body);
        $file = $plan->files[substr(self::PATH, 1)];
        self::assertSame($get->body, $file->body);
        self::assertSame('text/plain', $file->mediaType);
        self::assertSame(['Content-Type' => ['text/plain'], 'Cache-Control' => ['no-store']], $get->headers);
        self::assertSame(200, $head->statusCode);
        self::assertSame($get->headers, $head->headers);
        self::assertSame('', $head->body);
        self::assertSame(405, $post->statusCode);
        self::assertSame(['GET, HEAD'], $post->headers['Allow']);
        self::assertNull($resolver->resolve(new EndpointContext('https://other.example.test', 'GET', self::PATH)));
        self::assertNull($resolver->resolve(new EndpointContext($origin, 'GET', self::PATH . '.txt')));
    }

    public function testLocalOriginsWarnOnlyInPreviewProfiles(): void
    {
        $standard = Standard::AppleMerchant;
        foreach (['http://store.example.test', 'https://web', 'https://store.example.test:8443'] as $origin) {
            self::assertSame(Severity::Error, $standard->publicationOriginIssue($origin)?->severity);
            self::assertSame(
                Severity::Warning,
                $standard->publicationOriginIssue($origin, ValidationProfile::Development)?->severity,
            );
        }

        $document = $standard->provide(['content' => self::PROOF]);
        $this->expectException(InvalidDocument::class);
        Endpoint::discovery($document, 'https://web');
    }

    public function testMalformedOriginIsRejectedDuringPreview(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Standard::AppleMerchant->publicationOriginIssue('http://web/path', ValidationProfile::Development);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidProofs(): iterable
    {
        yield 'empty' => [''];
        yield 'odd hex' => ['abc'];
        yield 'binary' => ["ab\0cd"];
        yield 'too large' => [str_repeat('ab', 32769)];
        yield 'PEM marker' => ['-----BEGIN PRIVATE KEY-----'];
        yield 'hex-encoded PEM marker' => [bin2hex('-----BEGIN PRIVATE KEY-----')];
    }

    #[DataProvider('invalidProofs')]
    public function testInvalidProofIsRejectedInEveryProfile(string $proof): void
    {
        $document = Standard::AppleMerchant->provide(['content' => $proof]);
        foreach (ValidationProfile::cases() as $profile) {
            try {
                Endpoint::discovery($document, self::ORIGIN, $profile);
                self::fail('An invalid proof must not be published.');
            } catch (InvalidDocument $error) {
                self::assertSame('content', $error->issue->path);
            }
        }
    }
}
