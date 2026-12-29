<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

use Alianet\WellKnown\Http\EndpointUri;
use Alianet\WellKnown\Http\Origin;

/** @internal */
final class OAuthMetadata
{
    public const array NON_INTERACTIVE_GRANTS = [
        'client_credentials', 'password', 'refresh_token', 'urn:ietf:params:oauth:grant-type:jwt-bearer',
        'urn:ietf:params:oauth:grant-type:saml2-bearer', 'urn:ietf:params:oauth:grant-type:device_code',
        'urn:ietf:params:oauth:grant-type:token-exchange',
    ];

    private const string TOKEN_AUTH_ALGORITHMS = 'token_endpoint_auth_signing_alg_values_supported';

    private const array PROHIBITED_RESOURCE_ALGORITHMS = [
        'resource_signing_alg_values_supported' => ['none'],
        'dpop_signing_alg_values_supported' => ['none', 'HS256', 'HS384', 'HS512'],
    ];

    /** @return array<string, bool|string|list<string>> */
    public static function data(Standard $standard, Fields $fields, ValidationProfile $profile): array
    {
        return $standard === Standard::OAuthResource
            ? self::resourceData($fields, $profile)
            : self::serverData($standard, $fields, $profile);
    }

    /** RFC 6749 §3.3, one scope-token per metadata entry. */
    public static function isScopeToken(string $value): bool
    {
        return preg_match('/\A[\x21\x23-\x5b\x5d-\x7e]+\z/', $value) === 1;
    }

    /** @return array<string, string|list<string>> */
    private static function serverData(Standard $standard, Fields $fields, ValidationProfile $profile): array
    {
        [$identifier, $requiredUrls, $optionalUrls, $requiredLists, $optionalLists] = self::fieldNames($standard, $fields);
        $fields->only($identifier, ...$requiredUrls, ...$optionalUrls, ...$requiredLists, ...$optionalLists);
        $data = [$identifier => Discovery::identifier($fields, $identifier, $profile)];
        if (strncasecmp($data[$identifier], 'http://', 7) === 0) {
            $message = $standard === Standard::OpenId
                ? 'OpenID Connect Discovery requires an HTTPS issuer.'
                : 'RFC 8414 requires an HTTPS issuer.';
            $fields->warn($identifier, 'invalid_identifier', $message);
        }
        foreach ([...$requiredUrls, ...$optionalUrls] as $key) {
            if (!$fields->has($key) && !\in_array($key, $requiredUrls, true)) {
                continue;
            }

            $data[$key] = self::serverUrl($fields, $key);
        }

        foreach ($requiredLists as $key) {
            $data[$key] = self::listValues($fields, $key);
        }
        $data += self::optionalLists($fields, $optionalLists, $standard !== Standard::OAuthServer);

        if ($standard !== Standard::OpenId) {
            self::validateJwtAuthentication($fields, $data);
        }

        return $data;
    }

    /**
     * @param list<string> $keys
     *
     * @return array<string, non-empty-list<string>>
     */
    private static function optionalLists(Fields $fields, array $keys, bool $omitEmpty): array
    {
        $data = [];
        foreach ($keys as $key) {
            if (!$fields->has($key) || ($omitEmpty && $fields->map($key) === [])) {
                continue;
            }

            $data[$key] = self::listValues($fields, $key);
        }

        return $data;
    }

    /** @return array<string, bool|string|list<string>> */
    private static function resourceData(Fields $fields, ValidationProfile $profile): array
    {
        $links = ['resource_documentation', 'jwks_uri', 'resource_policy_uri', 'resource_tos_uri'];
        $flags = ['tls_client_certificate_bound_access_tokens', 'dpop_bound_access_tokens_required'];
        $lists = [
            'authorization_servers', 'scopes_supported', 'bearer_methods_supported',
            'resource_signing_alg_values_supported', 'authorization_details_types_supported',
            'dpop_signing_alg_values_supported',
        ];
        $fields->only('resource', 'resource_name', ...$links, ...$flags, ...$lists);
        $resource = Discovery::identifier($fields, 'resource', $profile);
        if (strncasecmp($resource, 'http://', 7) === 0) {
            $fields->warn('resource', 'invalid_identifier', 'RFC 9728 requires an HTTPS resource identifier.');
        }

        $data = ['resource' => $resource];
        foreach ($links as $key) {
            if (!$fields->has($key)) {
                continue;
            }

            $data[$key] = self::httpUrl($fields, $key, $key === 'jwks_uri');
        }
        if ($fields->has('resource_name')) {
            $data['resource_name'] = $fields->string('resource_name');
        }
        foreach ($flags as $key) {
            if (!$fields->has($key)) {
                continue;
            }

            $data[$key] = $fields->bool($key);
        }

        return $data + self::resourceLists($fields, $lists);
    }

    /**
     * @param list<string> $lists
     *
     * @return array<string, list<string>>
     */
    private static function resourceLists(Fields $fields, array $lists): array
    {
        $data = [];
        foreach ($lists as $key) {
            if (!$fields->has($key)) {
                continue;
            }

            $values = self::resourceList($fields, $key);
            if ($values === [] && $key !== 'bearer_methods_supported') {
                continue;
            }

            if ($key === 'authorization_servers') {
                foreach ($values as $index => $value) {
                    Discovery::identifier($fields->record(['issuer' => $value], "$key.$index"), 'issuer');
                }
            }

            $data[$key] = $values;
        }

        return $data;
    }

    /** @return non-empty-list<string> */
    private static function scopes(Fields $fields): array
    {
        $scopes = [];
        foreach ($fields->list('scopes_supported') as $index => $value) {
            $path = "scopes_supported.$index";
            if (!\is_string($value) || $value === '') {
                $fields->fail($path, 'string_required', 'Expected a non-empty UTF-8 string without control characters.');
            }
            if (!self::isScopeToken($value)) {
                $fields->fail($path, 'invalid_format', 'Invalid list item format.');
            }
            $scopes[] = $value;
        }

        return $scopes;
    }

    /** @return list<string> */
    private static function resourceList(Fields $fields, string $key): array
    {
        if ($fields->map($key) === []) {
            return [];
        }

        if ($key === 'scopes_supported') {
            return self::scopes($fields);
        }

        $pattern = match ($key) {
            'bearer_methods_supported' => '/\A(?:header|body|query)\z/',
            default => null,
        };
        $values = $fields->strings($key, $pattern);
        if (array_intersect($values, self::PROHIBITED_RESOURCE_ALGORITHMS[$key] ?? []) !== []) {
            $fields->fail($key, 'invalid_signing_algorithm', 'This metadata field contains a prohibited algorithm.');
        }

        return $values;
    }

    /** @return array{string, list<string>, list<string>, list<string>, list<string>} */
    private static function fieldNames(Standard $standard, Fields $fields): array
    {
        $openid = $standard === Standard::OpenId;
        $requiredUrls = ['authorization_endpoint', 'token_endpoint'];
        $optionalUrls = ['registration_endpoint', 'service_documentation'];
        $requiredLists = ['response_types_supported'];
        $optionalLists = ['scopes_supported', 'grant_types_supported', 'token_endpoint_auth_methods_supported'];
        if ($openid) {
            if (!$fields->has('token_endpoint') && self::implicitOnly($fields)) {
                $requiredUrls = ['authorization_endpoint'];
                $optionalUrls[] = 'token_endpoint';
            }
            $requiredUrls[] = 'jwks_uri';
            $optionalUrls[] = 'userinfo_endpoint';
            $requiredLists[] = 'subject_types_supported';
            $requiredLists[] = 'id_token_signing_alg_values_supported';
            $optionalLists[] = 'claims_supported';
        } else {
            $uma = $standard === Standard::Uma2Configuration;
            if ($uma) {
                $optionalUrls[] = 'claims_interaction_endpoint';
                $optionalLists[] = 'uma_profiles_supported';
            }
            [$requiredUrls, $optionalUrls] = self::serverUrls($fields, $requiredUrls, $optionalUrls, $uma);
            array_push(
                $optionalUrls,
                'jwks_uri',
                'op_policy_uri',
                'op_tos_uri',
                'revocation_endpoint',
                'introspection_endpoint',
            );
            array_push(
                $optionalLists,
                'response_modes_supported',
                'ui_locales_supported',
                'revocation_endpoint_auth_methods_supported',
                'revocation_endpoint_auth_signing_alg_values_supported',
                'introspection_endpoint_auth_methods_supported',
                'introspection_endpoint_auth_signing_alg_values_supported',
            );
        }
        $optionalLists[] = 'code_challenge_methods_supported';
        $optionalLists[] = self::TOKEN_AUTH_ALGORITHMS;

        return ['issuer', $requiredUrls, $optionalUrls, $requiredLists, $optionalLists];
    }

    private static function implicitOnly(Fields $fields): bool
    {
        return $fields->has('grant_types_supported')
            && $fields->map('grant_types_supported') !== []
            && array_diff($fields->strings('grant_types_supported'), ['implicit']) === []
            && $fields->has('response_types_supported')
            && array_diff($fields->strings('response_types_supported'), ['id_token', 'id_token token', 'token id_token']) === [];
    }

    /** @return non-empty-list<string> */
    private static function umaProfiles(Fields $fields): array
    {
        $profiles = $fields->strings('uma_profiles_supported');
        foreach ($profiles as $index => $uri) {
            if (EndpointUri::hasAbsoluteUriSyntax($uri)) {
                continue;
            }

            $fields->fail("uma_profiles_supported.$index", 'invalid_format', 'Expected an absolute UMA profile URI.');
        }

        return $profiles;
    }

    /** @return non-empty-list<string> */
    private static function listValues(Fields $fields, string $key): array
    {
        if ($key === 'scopes_supported') {
            return self::scopes($fields);
        }

        if ($key === 'uma_profiles_supported') {
            return self::umaProfiles($fields);
        }

        $pattern = match ($key) {
            'subject_types_supported' => '/\A(?:public|pairwise)\z/',
            default => null,
        };
        $values = $fields->strings($key, $pattern);
        if ($key === 'id_token_signing_alg_values_supported' && !\in_array('RS256', $values, true)) {
            $fields->fail($key, 'rs256_required', 'OpenID Connect discovery requires RS256 support.');
        }
        if (str_ends_with($key, '_auth_signing_alg_values_supported') && \in_array('none', $values, true)) {
            $fields->fail($key, 'invalid_signing_algorithm', 'JWT endpoint authentication requires a signature.');
        }

        return $values;
    }

    /**
     * @param list<string> $required
     * @param list<string> $optional
     *
     * @return array{list<string>, list<string>}
     */
    private static function serverUrls(Fields $fields, array $required, array $optional, bool $omitEmpty): array
    {
        if (!$fields->has('grant_types_supported') || ($omitEmpty && $fields->map('grant_types_supported') === [])) {
            return [$required, $optional];
        }

        $grants = $fields->strings('grant_types_supported');
        if (!$fields->has('authorization_endpoint') && array_diff($grants, self::NON_INTERACTIVE_GRANTS) === []) {
            return [['token_endpoint'], ['authorization_endpoint', ...$optional]];
        }
        if (!$fields->has('token_endpoint') && array_diff($grants, ['implicit']) === []) {
            return [['authorization_endpoint'], ['token_endpoint', ...$optional]];
        }

        return [$required, $optional];
    }

    private static function serverUrl(Fields $fields, string $key): string
    {
        $informational = \in_array($key, ['service_documentation', 'op_policy_uri', 'op_tos_uri'], true);

        return self::httpUrl($fields, $key, !$informational);
    }

    private static function httpUrl(Fields $fields, string $key, bool $httpsRequired): string
    {
        $url = $fields->string($key);
        preg_match('~\Ahttps?://[^/?#]+~i', $url, $authority);
        $origin = Origin::tryFromString($authority[0] ?? '');
        if (
            $origin === null || ($httpsRequired && $origin->scheme !== 'https')
            || !EndpointUri::hasAbsoluteUriSyntax($url) || str_contains($url, '#')
        ) {
            $fields->fail(
                $key,
                'invalid_https_url',
                $httpsRequired ? 'Expected an HTTPS URL without credentials or a fragment.'
                    : 'Expected an HTTP(S) URL without credentials or a fragment.',
            );
        }

        return $url;
    }

    /** @param array<string, string|list<string>> $data */
    private static function validateJwtAuthentication(Fields $fields, array $data): void
    {
        foreach (['token', 'revocation', 'introspection'] as $endpoint) {
            $methods = $data[$endpoint . '_endpoint_auth_methods_supported'] ?? [];
            $algorithms = $endpoint . '_endpoint_auth_signing_alg_values_supported';
            if (
                isset($data[$algorithms]) || !\is_array($methods)
                || array_intersect(['private_key_jwt', 'client_secret_jwt'], $methods) === []
            ) {
                continue;
            }

            $fields->fail($algorithms, 'list_required', 'Declare signing algorithms for JWT client authentication.');
        }
    }
}
