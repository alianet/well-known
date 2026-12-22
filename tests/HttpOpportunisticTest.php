<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResolver;
use Alianet\WellKnown\Publication\AssessmentStatus;
use Alianet\WellKnown\Publication\PublicationAssessor;
use PHPUnit\Framework\TestCase;

final class HttpOpportunisticTest extends TestCase
{
    public function testOriginBindingAndWithdrawal(): void
    {
        $standard = Standard::HttpOpportunistic;
        $document = $standard->provide(['origins' => ['HTTP://Example.COM:80', 'http://[::1]:8080']]);
        self::assertSame("[\"http://example.com\",\"http://[::1]:8080\"]\n", $standard->render($document)->body);
        self::assertNull((new EndpointResolver([]))->resolve(new EndpointContext('http://example.com', 'GET', $standard->path())));
        foreach (ValidationProfile::cases() as $profile) {
            $result = PublicationAssessor::document($document, 'http://[::1]:8080', profile: $profile);
            self::assertSame(AssessmentStatus::Accepted, $result->publication);
            self::assertSame(['deprecated_registration'], array_column($result->issues, 'code'));
            foreach (['https://example.com', 'http://example.net', 'http://[::1]'] as $origin) {
                $invalid = PublicationAssessor::document($document, $origin, profile: $profile);
                self::assertSame(AssessmentStatus::Invalid, $invalid->publication);
            }
        }
    }

    public function testInvalidLists(): void
    {
        $standard = Standard::HttpOpportunistic;
        foreach (ValidationProfile::cases() as $profile) {
            foreach ([
                [], [false], ['http://example.org/'], ['http://example.org/path'], ['http://user@example.org'],
                ['http://example.org?q'], ['http://example.org#fragment'], ['https://example.org'],
                ['http://example.org', 'HTTP://EXAMPLE.ORG:80'], ['http://xn--bcher-kva.example'],
                ["http://example.org\r\n"], ['-----BEGIN PRIVATE KEY-----'],
            ] as $origins) {
                $result = $standard->validate($standard->provide(['origins' => $origins]), profile: $profile);
                self::assertFalse($result->isValid());
                self::assertStringNotContainsString('PRIVATE KEY', $result->issues[0]->message);
            }
        }
    }

    public function testSizeLimit(): void
    {
        $standard = Standard::HttpOpportunistic;
        $origins = [];
        for ($i = 0; $i < 5000; ++$i) {
            $origins[] = 'http://' . str_repeat('a', 45) . $i . '.example.org';
        }
        $result = $standard->validate($standard->provide(['origins' => $origins]));
        self::assertSame('document_too_large', $result->issues[0]->code);
    }
}
