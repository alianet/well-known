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

final class RelatedWebsiteSetTest extends TestCase
{
    private const array MEMBER = ['mediaType' => 'application/json', 'content' => '{"primary":"https://owner.example"}'];
    private const string PRIMARY = <<<'JSON'
        {
          "primary":"https://owner.example",
          "associatedSites":["https://shop.example"],
          "serviceSites":["https://login.example"],
          "ccTLDs":{"https://shop.example":["https://shop.de"]},
          "rationaleBySite":{"https://shop.example":"Shared branding","https://login.example":"Account access"}
        }
        JSON;

    public function testRolesAndTransport(): void
    {
        $standard = Standard::RelatedWebsiteSet;
        self::assertNull((new EndpointResolver([]))->resolve(new EndpointContext('https://shop.example', 'GET', $standard->path())));
        foreach (ValidationProfile::cases() as $profile) {
            $owner = 'https://OWNER.example:443';
            $shop = 'https://shop.example';
            foreach ([
                [self::MEMBER, $shop, $owner],
                [['role' => 'primary'] + self::MEMBER, $owner, $shop],
                [['content' => self::PRIMARY] + self::MEMBER, $owner, $shop],
            ] as [$fields, $origin, $wrong]) {
                $document = $standard->provide($fields);
                $result = PublicationAssessor::document($document, $origin, profile: $profile);
                self::assertSame(AssessmentStatus::Accepted, $result->publication);
                self::assertSame(['deprecated_registration'], array_column($result->issues, 'code'));
                self::assertSame(AssessmentStatus::Invalid, PublicationAssessor::document($document, $wrong, profile: $profile)->publication);
            }

            $insecure = $standard->provide(['content' => str_replace('https:', 'http:', self::PRIMARY)] + self::MEMBER);
            $issues = $standard->validate($insecure, profile: $profile)->issues;
            self::assertSame(
                $profile === ValidationProfile::Strict ? ['insecure_site'] : ['insecure_site', 'deprecated_registration'],
                array_column($issues, 'code'),
            );

            $local = $standard->provide(['content' => '{"primary":"http://app:8080"}'] + self::MEMBER);
            $result = PublicationAssessor::document($local, 'http://[::1]:8000', profile: $profile);
            self::assertSame($profile === ValidationProfile::Strict ? AssessmentStatus::Invalid : AssessmentStatus::Accepted, $result->publication);
            self::assertSame($profile !== ValidationProfile::Strict, $standard->validate($local, profile: $profile)->isValid());
        }
    }

    public function testSuppliedBytesAndRejections(): void
    {
        $standard = Standard::RelatedWebsiteSet;
        $limit = str_pad(self::PRIMARY . "\r\n", 262144);
        $file = $standard->provide(['content' => $limit] + self::MEMBER);
        self::assertSame($limit, $standard->render($file)->body);
        foreach (ValidationProfile::cases() as $profile) {
            foreach ([
                $limit . ' ', '{}', '[]', '{"primary":false}', '{"primary":"https://owner.example/"}',
                '{"primary":"https://user@sensitive.example"}', '{"primary":"https://a.example","primary":"https://b.example"}',
                str_replace('Shared branding', '\u0000', self::PRIMARY),
                str_replace('Shared branding', '-----BEGIN PR\u0049VATE KEY-----', self::PRIMARY),
                str_replace('"Account access"', '{"kty":"RSA","d":"sensitive"}', self::PRIMARY),
                str_replace('https://shop.de', 'https://SHOP.example:443', self::PRIMARY),
                str_replace('https://login.example', 'https://OWNER.example', self::PRIMARY),
                str_replace('["https://login.example"]', '["https://shop.example"]', self::PRIMARY),
                str_replace('["https://shop.de"]', 'false', self::PRIMARY),
                str_replace('rationaleBySite', 'missing', self::PRIMARY),
                str_replace('"Account access"', 'null', self::PRIMARY),
            ] as $body) {
                $document = $standard->provide(['content' => $body] + self::MEMBER);
                $result = $standard->validate($document, profile: $profile);
                self::assertFalse($result->isValid());
                self::assertStringNotContainsString('sensitive', $result->issues[0]->message);
                self::assertStringNotContainsString('PRIVATE KEY', $result->issues[0]->message);
            }

            $member = $standard->provide(['role' => 'member', 'content' => self::PRIMARY] + self::MEMBER);
            self::assertFalse($standard->validate($member, profile: $profile)->isValid());
        }
    }
}
