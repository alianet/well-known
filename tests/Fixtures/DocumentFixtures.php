<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests\Fixtures;

use Alianet\WellKnown\Document\Standard;

final class DocumentFixtures
{
    /** @return array<string, array<string, mixed>> */
    public static function valid(): array
    {
        return [
            'security.txt' => [
                'contact' => ['mailto:security@example.com', 'https://example.com/report'],
                'expires' => '2027-06-01T00:00:00Z',
                'policy' => ['https://example.com/disclosure'],
                'preferred_languages' => ['en', 'pl'],
            ],
            'assetlinks.json' => [
                'statements' => [
                    [
                        'relation' => ['delegate_permission/common.handle_all_urls'],
                        'target' => [
                            'namespace' => 'android_app',
                            'package_name' => 'com.example.test',
                            'sha256_cert_fingerprints' => [str_repeat('ab:', 31) . 'ab'],
                        ],
                    ],
                ],
            ],
            'gpc.json' => ['gpc' => false, 'lastUpdate' => '2026-04-15'],
            'mta-sts.txt' => [
                'policy_mode' => 'testing',
                'mx' => ['mx.example.com', '*.example.net'],
                'max_age' => 604800,
            ],
            'apple-app-site-association' => [
                'applinks' => [
                    'details' => [
                        [
                            'appIDs' => ['ABCDE12345.com.example.test'],
                            'components' => [
                                ['/' => '/private/*', 'exclude' => true],
                                ['/' => '/public/*', '?' => ['id' => '????']],
                            ],
                        ],
                    ],
                ],
                'webcredentials' => ['apps' => ['ABCDE12345.com.example.test']],
                'appclips' => ['apps' => ['ABCDE12345.com.example.test.Clip']],
            ],
        ];
    }

    /** @return array<string, array{Standard, array<string, mixed>, string, string}> */
    public static function invalid(): array
    {
        return [
            'security contact required' => [Standard::Security, [], 'list_required', 'contact'],
            'security expires required' => [
                Standard::Security, ['contact' => ['mailto:security@example.com']], 'string_required', 'expires',
            ],
            'security rejects expired document' => [
                Standard::Security,
                ['contact' => ['mailto:security@example.com'], 'expires' => '2026-11-30T00:00:00Z'],
                'expired',
                'expires',
            ],
            'security rejects plain HTTP' => [
                Standard::Security, ['contact' => ['http://example.com']], 'invalid_uri', 'contact.0',
            ],
            'security rejects credentialed URI' => [
                Standard::Security, ['contact' => ['https://a:b@example.com']], 'invalid_uri', 'contact.0',
            ],
            'security rejects field injection' => [
                Standard::Security,
                ['contact' => ["https://example.com\nExpires: tomorrow"]],
                'string_required',
                'contact.0',
            ],
            'security rejects encoded controls' => [
                Standard::Security, ['contact' => ['https://example.com/%0A']], 'invalid_uri', 'contact.0',
            ],
            'security rejects malformed expiry date' => [
                Standard::Security,
                ['contact' => ['mailto:security@example.com'], 'expires' => '2027-02-29T00:00:00Z'],
                'invalid_date',
                'expires',
            ],
            'security rejects multiple expiry values' => [
                Standard::Security,
                ['contact' => ['mailto:security@example.com'], 'expires' => ['2027-02-28T00:00:00Z']],
                'string_required',
                'expires',
            ],
            'security rejects raw encryption material' => [
                Standard::Security,
                [
                    'contact' => ['mailto:security@example.com'],
                    'expires' => '2027-02-28T00:00:00Z',
                    'encryption' => ['-----BEGIN PGP PRIVATE KEY BLOCK-----'],
                ],
                'invalid_uri',
                'encryption.0',
            ],
            'assetlinks statement list required' => [Standard::AssetLinks, [], 'list_required', 'statements'],
            'assetlinks relation required' => [
                Standard::AssetLinks, ['statements' => [['target' => []]]], 'list_required', 'statements.0.relation',
            ],
            'assetlinks invalid fingerprint' => [
                Standard::AssetLinks,
                ['statements' => [[
                    'relation' => ['delegate_permission/common.handle_all_urls'],
                    'target' => [
                        'namespace' => 'android_app',
                        'package_name' => 'com.example.test',
                        'sha256_cert_fingerprints' => ['FF:FF'],
                    ],
                ]]],
                'invalid_format',
                'statements.0.target.sha256_cert_fingerprints.0',
            ],
            'gpc rejects unknown configuration keys' => [
                Standard::Gpc, ['gpc' => true, 'last_update' => '2026-04-15'], 'unknown_field', 'last_update',
            ],
            'gpc typed boolean' => [Standard::Gpc, ['gpc' => 1], 'boolean_required', 'gpc'],
            'gpc invalid calendar date' => [
                Standard::Gpc, ['gpc' => true, 'lastUpdate' => '2025-02-29'], 'invalid_date', 'lastUpdate',
            ],
            'gpc requires explicit lastUpdate' => [Standard::Gpc, ['gpc' => true], 'string_required', 'lastUpdate'],
            'gpc refuses normalized hour overflow' => [
                Standard::Gpc, ['gpc' => false, 'lastUpdate' => '2026-11-30T24:00:00Z'], 'invalid_date', 'lastUpdate',
            ],
            'mta-sts invalid policy mode' => [
                Standard::MtaSts, ['policy_mode' => 'monitor'], 'invalid_mode', 'policy_mode',
            ],
            'mta-sts invalid max age' => [
                Standard::MtaSts, ['policy_mode' => 'none', 'max_age' => 31557601], 'invalid_max_age', 'max_age',
            ],
            'mta-sts missing mx' => [
                Standard::MtaSts, ['policy_mode' => 'enforce', 'max_age' => 86400], 'list_required', 'mx',
            ],
            'mta-sts rejects misplaced wildcard' => [
                Standard::MtaSts,
                ['policy_mode' => 'testing', 'max_age' => 86400, 'mx' => ['smtp.*.example.com']],
                'invalid_format',
                'mx.0',
            ],
            'aasa rejects empty service map' => [Standard::AppleAssociation, [], 'service_required', ''],
            'aasa rejects malformed app id' => [
                Standard::AppleAssociation, ['webcredentials' => ['apps' => ['com.example']]], 'invalid_format',
                'webcredentials.apps.0',
            ],
            'aasa rejects both app identifier forms' => [
                Standard::AppleAssociation,
                ['applinks' => ['details' => [[
                    'appID' => 'ABCDE12345.com.example.test',
                    'appIDs' => ['ABCDE12345.com.example.test'],
                    'components' => [['/' => '/*']],
                ]]]],
                'conflicting_fields',
                'applinks.details.0.appIDs',
            ],
            'aasa rejects query pattern with control characters' => [
                Standard::AppleAssociation,
                ['applinks' => ['details' => [[
                    'appID' => 'ABCDE12345.com.example.test',
                    'components' => [['?' => "a\r\nb"]],
                ]]]],
                'string_required',
                'applinks.details.0.components.0.?',
            ],
            'aasa rejects a non-boolean matcher option' => [
                Standard::AppleAssociation,
                ['applinks' => ['details' => [[
                    'appID' => 'ABCDE12345.com.example.test',
                    'components' => [['/' => '/*', 'percentEncoded' => 'false']],
                ]]]],
                'boolean_required',
                'applinks.details.0.components.0.percentEncoded',
            ],
            'aasa rejects unknown fields in defaults' => [
                Standard::AppleAssociation,
                ['applinks' => [
                    'details' => [[
                        'appID' => 'ABCDE12345.com.example.test',
                        'components' => [['/' => '/*']],
                    ]],
                    'defaults' => ['unknown' => true],
                ]],
                'unknown_field',
                'applinks.defaults.unknown',
            ],
            'aasa rejects oversized file' => [
                Standard::AppleAssociation,
                ['applinks' => ['details' => [[
                    'appIDs' => ['ABCDE12345.com.example.test'],
                    'components' => [['/' => '/*', 'comment' => str_repeat('a', 131072)]],
                ]]]],
                'document_too_large',
                '',
            ],
        ];
    }
}
