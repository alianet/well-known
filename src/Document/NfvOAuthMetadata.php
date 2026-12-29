<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

/** @internal ETSI GS NFV-SEC 022 V2.7.1, table 5.1.4-1. */
final class NfvOAuthMetadata
{
    public const string MTLS = 'tls_client_certificate_bound_access_tokens';
    public const array REQUIRED_LISTS = [
        'response_types_supported' => 'token nfv_token',
        'grant_types_supported' => 'client_credentials',
        'nfv_token_signing_alg_values_supported' => 'RS256',
    ];
    public const array FORBID_NONE = ['nfv_token_signing_alg_values_supported', 'token_endpoint_auth_methods_supported'];
    public const array OPTIONAL_LISTS = [
        'scopes_supported', 'nfv_token_encryption_alg_values_supported', 'nfv_token_encryption_enc_values_supported',
        'token_endpoint_auth_methods_supported', 'token_endpoint_auth_signing_alg_values_supported', 'claims_supported',
    ];

    /** @return array<string, bool|string|list<string>> */
    public static function data(Fields $fields, ValidationProfile $profile): array
    {
        $urls = ['token_endpoint', 'jwks_uri', 'authorization_endpoint', 'registration_endpoint'];
        $fields->only('issuer', self::MTLS, 'require_request_uri_registration', ...$urls, ...array_keys(self::REQUIRED_LISTS), ...self::OPTIONAL_LISTS);
        $issuer = Discovery::identifier($fields, 'issuer', $profile);
        if (strncasecmp($issuer, 'http://', 7) === 0) {
            $fields->warn('issuer', 'invalid_identifier', 'NFV discovery requires an HTTPS issuer.');
        }
        $data = ['issuer' => $issuer];
        foreach ($urls as $key) {
            if (!$fields->has($key) && $key !== 'token_endpoint' && $key !== 'jwks_uri') {
                continue;
            }

            $data[$key] = OAuthMetadata::serverUrl($fields, $key);
        }
        $data += self::lists($fields);
        if (!$fields->bool(self::MTLS)) {
            $fields->fail(self::MTLS, 'mtls_required', 'NFV requires certificate-bound access tokens.');
        }
        $data[self::MTLS] = true;
        if ($fields->has('require_request_uri_registration')) {
            $data['require_request_uri_registration'] = $fields->bool('require_request_uri_registration');
        }

        return $data;
    }

    /** @return array<string, non-empty-list<string>> */
    private static function lists(Fields $fields): array
    {
        $lists = [];
        foreach (self::REQUIRED_LISTS as $key => $required) {
            $lists[$key] = $fields->strings($key);
            if (\in_array($required, $lists[$key], true)) {
                continue;
            }

            $fields->fail($key, 'missing_capability', "NFV requires support for $required.");
        }
        $lists += OAuthMetadata::optionalLists($fields, self::OPTIONAL_LISTS, true);
        foreach (self::FORBID_NONE as $key) {
            if (!\in_array('none', $lists[$key] ?? [], true)) {
                continue;
            }

            $fields->fail($key, 'invalid_algorithm', 'NFV prohibits none.');
        }

        return $lists;
    }
}
