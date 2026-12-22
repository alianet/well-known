<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Document\Severity;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use PHPUnit\Framework\TestCase;

final class TpcdTest extends TestCase
{
    private const string BODY = <<<'JSON'
        {
          "FirstPartyOptOutPercentage": 25, "extension": true,
          "SubdomainOptOuts": [{"Subdomain":"sub.example.com","MatchSubdomains":false,
          "ThirdPartyOptOutPercentage":100,"extra":null}]
        }
        JSON;

    public function testSuppliedBytesAndBoundaries(): void
    {
        $standard = Standard::Tpcd;
        $limit = str_pad(self::BODY . "\r\n", 262144);
        $fields = ['mediaType' => 'application/json', 'content' => $limit];
        foreach (ValidationProfile::cases() as $profile) {
            $document = $standard->provide($fields);
            $result = $standard->validate($document, profile: $profile);
            self::assertTrue($result->isValid());
            self::assertSame(['deprecated_registration'], array_column($result->issues, 'code'));
            self::assertSame($limit, $standard->render($document, profile: $profile)->body);
            self::assertSame(
                $profile === ValidationProfile::Strict ? Severity::Error : Severity::Warning,
                $standard->publicationOriginIssue('http://localhost:8080', $profile)?->severity,
            );
            foreach (['{"SubdomainOptOuts":[{}]}', '{"SubdomainOptOuts":[]}', '{"ThirdPartyOptOutPercentage":0}',
                '{"FirstPartyOptOutPercentage":50.0}'] as $valid) {
                self::assertTrue($standard->validate($standard->provide(['content' => $valid] + $fields), profile: $profile)->isValid());
            }
            foreach ([
                $limit . ' ', '{', '[]', '{}', self::BODY . "\x00", '{"unknown":25}',
                '{"FirstPartyOptOutPercentage":10}', '{"ThirdPartyOptOutPercentage":null}',
                '{"ThirdPartyOptOutPercentage":"25"}', '{"ThirdPartyOptOutPercentage":false}',
                '{"SubdomainOptOuts":null}', '{"SubdomainOptOuts":{}}', '{"SubdomainOptOuts":[[]]}',
                '{"SubdomainOptOuts":[{"Subdomain":null}]}', '{"SubdomainOptOuts":[{"MatchSubdomains":1}]}',
                '{"SubdomainOptOuts":[{"FirstPartyOptOutPercentage":75}]}',
                '{"SubdomainOptOuts":[{"ThirdPartyOptOutPercentage":25.1}]}',
                str_replace('"extra":null', '"extra":"\u0000"', self::BODY),
                str_replace('"extra":null', '"extra":"-----BEGIN PR\u0049VATE KEY-----"', self::BODY),
                str_replace('"extra":null', '"extra":1,"extra":2', self::BODY),
                str_replace('"extra":null', '"kty":"RSA","d":"sensitive"', self::BODY),
            ] as $invalid) {
                $bad = $standard->provide(['content' => $invalid] + $fields);
                $result = $standard->validate($bad, profile: $profile);
                self::assertFalse($result->isValid());
                self::assertStringNotContainsString('sensitive', $result->issues[0]->message);
                self::assertStringNotContainsString('PRIVATE KEY', $result->issues[0]->message);
            }
        }
    }
}
