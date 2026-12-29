<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Capability\ResourceCatalog;
use Alianet\WellKnown\Document\Severity;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\ResponsePolicy;
use Alianet\WellKnown\Wire\HeaderRequirement;
use Alianet\WellKnown\Wire\HeaderRule;
use Alianet\WellKnown\Wire\HeaderValueComparison;
use Alianet\WellKnown\Wire\JsonDocumentParser;
use Alianet\WellKnown\Wire\ParseContext;
use Alianet\WellKnown\Wire\ParseOutcome;
use Alianet\WellKnown\Wire\ResponseHeaderPolicy;
use Alianet\WellKnown\Wire\TextParser;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class WireResponseHeaderPolicyTest extends TestCase
{
    public function testMissingHeaderContract(): void
    {
        self::assertSame('required', HeaderRequirement::Required->value);
        self::assertSame('recommended', HeaderRequirement::Recommended->value);
        self::assertSame('optional', HeaderRequirement::Optional->value);
        self::assertSame(Severity::Error, HeaderRequirement::Required->missingSeverity());
        self::assertSame(Severity::Warning, HeaderRequirement::Recommended->missingSeverity());
        self::assertNull(HeaderRequirement::Optional->missingSeverity());
    }

    public function testEveryDocumentHasAnExplicitContentTypePolicy(): void
    {
        $required = [
            Standard::OpenIdFederation, Standard::Security, Standard::Probing, Standard::ReputeTemplate,
            Standard::TorRelayRsa, Standard::TorRelayEd25519, Standard::AssetLinks, Standard::Gpc,
            Standard::JwtVcIssuer, Standard::PrivateTokenIssuerDirectory, Standard::SsfConfiguration,
            Standard::Uma2Configuration, Standard::NfvOAuthServer, Standard::OAuthServer, Standard::OAuthResource,
            Standard::OpenId, Standard::WebAuthn, Standard::MatrixClient, Standard::HttpOpportunistic,
            Standard::Terraform, Standard::OpenResourceDiscovery, Standard::ApiCatalog, Standard::TrafficAdvice,
        ];
        $opaque = [Standard::AppleMerchant, Standard::AppleMerchantTxt, Standard::DntPolicy];

        foreach (Standard::cases() as $standard) {
            $policy = ResponseHeaderPolicy::forStandard($standard);
            $type = $policy->rule('cOnTeNt-TyPe');
            self::assertNotNull($type, $standard->value);
            $expected = match (true) {
                \in_array($standard, $required, true) => HeaderRequirement::Required,
                \in_array($standard, $opaque, true) => HeaderRequirement::Optional,
                default => HeaderRequirement::Recommended,
            };
            self::assertSame($expected, $type->requirement, $standard->value);
            foreach ($policy->rules as $rule) {
                self::assertSame($rule, $policy->rule($rule->name, $rule->parameter));
                self::assertNotSame('', $rule->reference);
                self::assertNotNull($policy->rule($rule->name));
            }
            if ($expected === HeaderRequirement::Optional) {
                self::assertSame([], $type->values);
                continue;
            }
            self::assertContains(explode(';', $standard->mediaType())[0], $type->values, $standard->value);
        }
    }

    public function testContentTypeParametersAreSeparateFromTheField(): void
    {
        foreach ([Standard::Security, Standard::OpenResourceDiscovery] as $standard) {
            $policy = ResponseHeaderPolicy::forStandard($standard);
            $charset = $policy->rule('Content-Type', 'CHARSET');
            self::assertSame(HeaderRequirement::Required, $charset?->requirement);
            self::assertSame(['utf-8'], $charset->values);
            self::assertNull($policy->rule('Content-Type', ''));
            self::assertNull($policy->rule("Content-Type\r\n"));
        }
        $mta = ResponseHeaderPolicy::forStandard(Standard::MtaSts);
        self::assertSame(HeaderRequirement::Recommended, $mta->rule('Content-Type')?->requirement);
        self::assertSame(['utf-8', 'us-ascii'], $mta->rule('Content-Type', 'charset')?->values);
        foreach ([Standard::MtaSts, Standard::Microsoft, Standard::Probing] as $standard) {
            self::assertSame(
                HeaderRequirement::Optional,
                ResponseHeaderPolicy::forStandard($standard)->rule('Content-Type', 'charset')?->requirement
            );
        }

        $catalog = ResponseHeaderPolicy::forStandard(Standard::ApiCatalog);
        self::assertSame(['application/linkset+json'], $catalog->rule('Content-Type')?->values);
        self::assertSame(HeaderRequirement::Optional, $catalog->rule('Link')?->requirement);
        $profile = $catalog->rule('Content-Type', 'profile');
        self::assertSame(HeaderRequirement::Recommended, $profile?->requirement);
        self::assertSame(['https://www.rfc-editor.org/info/rfc9727'], $profile->values);
    }

    public function testPublicationDoesNotImposeCorsOrCacheDefaultsOnReaders(): void
    {
        foreach ([Standard::OAuthServer, Standard::OAuthResource, Standard::Jwks] as $standard) {
            $resource = ResourceCatalog::get($standard->value);
            self::assertNotNull($resource);
            $publisher = ResponsePolicy::forResource($resource);
            self::assertTrue($publisher->allowsAnyOrigin);
            self::assertSame('no-store', $publisher->cacheControl);
            $reader = ResponseHeaderPolicy::forStandard($standard);
            self::assertNull($reader->rule('Access-Control-Allow-Origin'));
            self::assertNull($reader->rule('Cache-Control'));
        }

        foreach ([Standard::MatrixClient, Standard::Nostr, Standard::DidWeb, Standard::OpenId] as $standard) {
            $rule = ResponseHeaderPolicy::forStandard($standard)->rule('access-control-allow-origin');
            self::assertSame(HeaderRequirement::Recommended, $rule?->requirement);
            self::assertSame($standard === Standard::OpenId ? [] : ['*'], $rule->values);
        }
        $matrix = ResponseHeaderPolicy::forStandard(Standard::MatrixClient);
        self::assertSame(['GET'], $matrix->rule('Access-Control-Allow-Methods')?->values);
        self::assertSame(
            ['X-Requested-With', 'Content-Type', 'Authorization'],
            $matrix->rule('Access-Control-Allow-Headers')?->values
        );
        self::assertNull(
            ResponseHeaderPolicy::forStandard(Standard::MatrixServer)->rule('Access-Control-Allow-Origin')
        );
    }

    public function testAdditionalCacheRecommendations(): void
    {
        $policy = ResponseHeaderPolicy::forStandard(Standard::AgentCard);
        self::assertSame(HeaderRequirement::Recommended, $policy->rule('Cache-Control')?->requirement);
        self::assertSame(HeaderRequirement::Recommended, $policy->rule('Cache-Control', 'MAX-AGE')?->requirement);
        self::assertSame(HeaderRequirement::Recommended, $policy->rule('etag')?->requirement);
        self::assertSame(HeaderRequirement::Optional, $policy->rule('Last-Modified')?->requirement);
        self::assertNull($policy->rule('Retry-After'));
        self::assertSame(
            HeaderRequirement::Recommended,
            ResponseHeaderPolicy::forStandard(Standard::ReputeTemplate)->rule('Expires')?->requirement
        );
    }

    public function testOfflineParsingKeepsItsOwnMissingTypeAndToleranceRules(): void
    {
        foreach (ValidationProfile::cases() as $profile) {
            $parser = new JsonDocumentParser(Standard::AssetLinks, $profile);
            $input = '[{"include":"https://example.org/list"}]';
            self::assertSame(ParseOutcome::Parsed, $parser->parse($input, self::context(null))->outcome);
            self::assertSame(
                ParseOutcome::Parsed,
                $parser->parse($input, self::context('Application/JSON'))->outcome
            );
            self::assertSame(
                ParseOutcome::Unsupported,
                $parser->parse($input, self::context('text/html'))->outcome
            );
            $matrix = new JsonDocumentParser(Standard::MatrixServer, $profile);
            self::assertSame(
                ParseOutcome::Parsed,
                $matrix->parse('{"m.server":"example.org"}', self::context('text/plain'))->outcome
            );
            $at = new TextParser(Standard::Atproto, $profile);
            self::assertSame(
                ParseOutcome::Parsed,
                $at->parse('did:web:example.org', self::context('application/octet-stream'))->outcome
            );
            $text = new TextParser(Standard::ReputeTemplate, $profile);
            self::assertSame(
                ParseOutcome::Unsupported,
                $text->parse('invalid', self::context('text/html'))->outcome
            );
        }
    }

    public function testAlternateRepresentationsReachTheJsonParser(): void
    {
        foreach ([
            [Standard::DidWeb, ['application/json', 'application/did+json', 'application/did+ld+json']],
            [Standard::Jwks, ['application/jwk-set+json', 'application/json']],
            [Standard::Mud, ['application/json', 'application/mud+json']],
            [Standard::TrafficAdvice, ['application/trafficadvice+json']],
        ] as [$standard, $types]) {
            self::assertSame($types, ResponseHeaderPolicy::forStandard($standard)->contentType->values);
            foreach (ValidationProfile::cases() as $profile) {
                $parser = new JsonDocumentParser($standard, $profile);
                foreach ($types as $type) {
                    self::assertTrue(ResponseHeaderPolicy::forStandard($standard)->contentType->matchesValues([strtoupper($type)]));
                    self::assertSame(ParseOutcome::Invalid, $parser->parse('{', self::context(strtoupper($type)))->outcome);
                }
                self::assertSame(ParseOutcome::Unsupported, $parser->parse('{', self::context('text/plain'))->outcome);
            }
        }
    }

    public function testComparisonContractForEveryRule(): void
    {
        self::assertCount(46, Standard::cases());
        foreach (Standard::cases() as $standard) {
            foreach (ResponseHeaderPolicy::forStandard($standard)->rules as $rule) {
                $expected = match (true) {
                    $rule->parameter === 'profile', $rule->name === 'Access-Control-Allow-Methods' => HeaderValueComparison::AllExact,
                    $rule->name === 'Access-Control-Allow-Headers' => HeaderValueComparison::AllAsciiInsensitive,
                    $rule->name === 'Access-Control-Allow-Origin' && $rule->values !== [] => HeaderValueComparison::SingleExact,
                    default => HeaderValueComparison::SingleAsciiInsensitive,
                };
                self::assertSame($expected, $rule->comparison, $standard->value . ':' . $rule->name);
                if ($rule->values === []) {
                    self::assertTrue($rule->matchesValues([]));
                    self::assertTrue($rule->matchesValues(['arbitrary']));
                    continue;
                }
                self::assertFalse($rule->matchesValues([]));
                self::assertFalse($rule->matchesValues(['unrelated']));
                $single = $expected === HeaderValueComparison::SingleExact || $expected === HeaderValueComparison::SingleAsciiInsensitive;
                if ($single) {
                    foreach ($rule->values as $value) {
                        self::assertTrue($rule->matchesValues([$value]));
                        self::assertFalse($rule->matchesValues([$value . '-suffix']));
                        self::assertFalse($rule->matchesValues([' ' . $value]));
                    }
                    self::assertFalse($rule->matchesValues([$rule->values[0], $rule->values[0]]));
                } else {
                    self::assertTrue($rule->matchesValues([...array_reverse($rule->values), 'extra']));
                    foreach (array_keys($rule->values) as $index) {
                        $missing = $rule->values;
                        unset($missing[$index]);
                        self::assertFalse($rule->matchesValues(array_values($missing)));
                    }
                }
            }
        }
    }

    public function testTextMimeRegressionInEveryValidationProfile(): void
    {
        foreach (ValidationProfile::cases() as $profile) {
            foreach ([Standard::Security, Standard::Probing, Standard::ReputeTemplate,
                Standard::TorRelayRsa, Standard::TorRelayEd25519, Standard::MtaSts,
                Standard::Trust, Standard::Csvm, Standard::Funding, Standard::IcDomains] as $standard) {
                $parser = new TextParser($standard, $profile);
                self::assertNotSame(ParseOutcome::Unsupported, $parser->parse('invalid', new ParseContext(mediaType: 'TEXT/PLAIN', parameters: ['charset' => 'UTF-8']))->outcome, $standard->value);
                self::assertSame(ParseOutcome::Unsupported, $parser->parse('invalid', self::context('application/json'))->outcome, $standard->value);
                self::assertNotSame(ParseOutcome::Unsupported, $parser->parse('invalid', self::context(null))->outcome, $standard->value);
            }
        }
        self::assertTrue(HeaderValueComparison::SingleExact->matches(['GET', 'POST'], ['POST']));
        self::assertFalse(HeaderValueComparison::SingleExact->matches(['GET', 'POST'], ['post']));
        self::assertFalse(HeaderValueComparison::SingleExact->matches(['GET', 'POST'], ['GET', 'POST']));
        self::assertFalse(HeaderValueComparison::SingleAsciiInsensitive->matches(['Ä'], ['ä']));
        self::assertFalse(HeaderValueComparison::AllAsciiInsensitive->matches(['Ä'], ['ä']));
    }

    public function testCaseAndTokenBoundaries(): void
    {
        $catalog = ResponseHeaderPolicy::forStandard(Standard::ApiCatalog);
        $profile = $catalog->rule('Content-Type', 'profile');
        self::assertNotNull($profile);
        $uri = $profile->values[0];
        self::assertTrue($profile->matchesValues(['https://example.org/other', $uri]));
        self::assertFalse($profile->matchesValues([strtoupper($uri)]));
        self::assertFalse($profile->matchesValues([$uri . '/extra']));
        self::assertFalse($profile->matchesValues(['https://example.org/other ' . $uri]));
        self::assertFalse($profile->matchesValues(['"' . $uri . '"']));
        self::assertFalse($profile->matchesValues([str_replace('rfc9727', 'rfc%39727', $uri)]));
        $matrix = ResponseHeaderPolicy::forStandard(Standard::MatrixClient);
        $methods = $matrix->rule('Access-Control-Allow-Methods');
        self::assertNotNull($methods);
        self::assertTrue($methods->matchesValues(['POST', 'GET', 'OPTIONS']));
        self::assertFalse($methods->matchesValues(['get']));
        self::assertFalse($methods->matchesValues(['GET, POST']));
        self::assertFalse($methods->matchesValues(['*']));
        $headers = $matrix->rule('Access-Control-Allow-Headers');
        self::assertNotNull($headers);
        self::assertTrue($headers->matchesValues(['authorization', 'CONTENT-TYPE', 'x-requested-with', 'Extra']));
        self::assertFalse($headers->matchesValues(['authorization', 'CONTENT-TYPE']));
        self::assertFalse($headers->matchesValues(['*']));
        self::assertFalse($headers->matchesValues(['authorization,content-type,x-requested-with']));
        $origin = $matrix->rule('Access-Control-Allow-Origin');
        self::assertNotNull($origin);
        self::assertTrue($origin->matchesValues(['*']));
        self::assertFalse($origin->matchesValues(['https://example.org']));
        $charset = ResponseHeaderPolicy::forStandard(Standard::MtaSts)->rule('Content-Type', 'charset');
        self::assertNotNull($charset);
        self::assertTrue($charset->matchesValues(['UTF-8']));
        self::assertTrue($charset->matchesValues(['US-ASCII']));
        self::assertFalse($charset->matchesValues(['utf-8', 'us-ascii']));
        foreach (HeaderValueComparison::cases() as $comparison) {
            $open = new HeaderRule('Example', HeaderRequirement::Required, 'test', comparison: $comparison);
            self::assertTrue($open->matchesValues([]));
            self::assertTrue($open->matchesValues(['one', 'two']));
            self::assertSame(Severity::Error, $open->requirement->missingSeverity());
        }
    }

    private static function context(?string $type): ParseContext
    {
        return new ParseContext(new DateTimeImmutable('@0'), 'v1', 1, mediaType: $type);
    }
}
