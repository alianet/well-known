<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Wire;

use Alianet\WellKnown\Document\NfvOAuthMetadata;
use Alianet\WellKnown\Document\OAuthMetadata;
use Alianet\WellKnown\Document\SsfConfiguration;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Http\EndpointUri;
use Alianet\WellKnown\Wire\Model\JsonKind;
use Alianet\WellKnown\Wire\Model\JsonValue;
use SensitiveParameter;

/** @internal */
final readonly class MetadataProfile
{
    private const string CIBA = 'urn:openid:params:grant-type:ciba';
    private const array ENDPOINTS = [
        'authorization_endpoint', 'token_endpoint', 'userinfo_endpoint', 'registration_endpoint',
        'introspection_endpoint', 'revocation_endpoint', 'device_authorization_endpoint',
        'pushed_authorization_request_endpoint', 'end_session_endpoint', 'check_session_iframe',
        'backchannel_authentication_endpoint', 'jwks_uri',
    ];
    private const array FLAGS = [
        'claims_parameter_supported', 'request_parameter_supported', 'request_uri_parameter_supported',
        'require_request_uri_registration', 'frontchannel_logout_supported', 'frontchannel_logout_session_supported',
        'backchannel_logout_supported', 'backchannel_logout_session_supported', 'backchannel_user_code_parameter_supported',
        'tls_client_certificate_bound_access_tokens', 'require_signed_request_object',
        'require_pushed_authorization_requests', 'authorization_response_iss_parameter_supported',
    ];
    private const array LISTS = [
        'response_types_supported', 'grant_types_supported', 'response_modes_supported', 'subject_types_supported',
        'scopes_supported', 'claims_supported', 'acr_values_supported', 'display_values_supported',
        'claim_types_supported', 'claims_locales_supported', 'ui_locales_supported', 'code_challenge_methods_supported',
        'backchannel_token_delivery_modes_supported', 'backchannel_authentication_request_signing_alg_values_supported',
        'authorization_details_types_supported', 'dpop_signing_alg_values_supported', 'protected_resources',
    ];

    public function __construct(private JsonProfile $rules) {}

    public function check(Standard $standard, JsonValue $root): void
    {
        if ($standard === Standard::JwtVcIssuer) {
            $this->jwtVcIssuer($root);
            return;
        }
        $this->rules->text($root, 'signed_metadata', static fn(string $s): bool
            => preg_match('/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\z/', $s) === 1, true);
        if ($standard === Standard::OAuthResource) {
            $this->resource($root);
            return;
        }

        $this->serverFields($root);
        if ($standard === Standard::Uma2Configuration) {
            $this->rules->text($root, 'claims_interaction_endpoint', $this->endpoint(...), true);
            if ($root->member('uma_profiles_supported') !== null) {
                $this->rules->strings($root, 'uma_profiles_supported', EndpointUri::hasAbsoluteUriSyntax(...));
            }
        }
        if ($standard === Standard::NfvOAuthServer) {
            $this->nfv($root);
            return;
        }
        $this->lists($root);
        $this->grants($root, $standard === Standard::OpenId);
        $this->dependencies($root);
    }

    public function ssf(JsonValue $root): void
    {
        $this->rules->text($root, 'issuer', $this->issuer(...));
        $this->rules->text($root, 'spec_version', static fn(string $s): bool => preg_match(SsfConfiguration::VERSION, $s) === 1, true);
        $this->rules->text($root, 'default_subjects', static fn(string $s): bool => \in_array($s, ['ALL', 'NONE'], true), true);
        foreach (SsfConfiguration::ENDPOINTS as $key) {
            $this->rules->text($root, $key, SsfConfiguration::endpoint(...), true);
        }
        if ($root->member('delivery_methods_supported') !== null) {
            $this->rules->strings($root, 'delivery_methods_supported', static fn(string $s): bool => preg_match(SsfConfiguration::METHOD, $s) === 1);
        }
        if ($root->member('critical_subject_members') !== null) {
            $this->rules->strings($root, 'critical_subject_members', static fn(string $s): bool => preg_match('/\p{Cc}/u', $s) === 0);
        }
        if ($root->member('authorization_schemes') === null) {
            return;
        }
        foreach ($this->rules->objects($root, 'authorization_schemes') as $scheme) {
            $this->rules->text($scheme, 'spec_urn', static fn(string $s): bool
                => preg_match(SsfConfiguration::SCHEME, $s) === 1 && EndpointUri::hasAbsoluteUriSyntax($s));
        }
    }

    private function serverFields(JsonValue $root): void
    {
        $this->rules->text($root, 'issuer', $this->issuer(...));
        foreach (self::FLAGS as $name) {
            $this->rules->field($root, $name, JsonKind::Boolean, true);
        }
        foreach (self::ENDPOINTS as $name) {
            $this->rules->text($root, $name, $this->endpoint(...), true);
        }
        foreach (['service_documentation', 'op_policy_uri', 'op_tos_uri'] as $name) {
            $this->rules->text($root, $name, fn(string $s): bool => $this->rules->url($s, false), true);
        }
    }

    private function nfv(JsonValue $root): void
    {
        foreach (['token_endpoint', 'jwks_uri', NfvOAuthMetadata::MTLS] as $name) {
            $this->requireField($root, $name);
        }
        if ($root->member(NfvOAuthMetadata::MTLS)?->scalar() === false) {
            $this->rules->invalid($root);
        }
        $this->nfvLists($root);
    }

    private function nfvLists(JsonValue $root): void
    {
        foreach (NfvOAuthMetadata::REQUIRED_LISTS as $name => $required) {
            $this->listField($root, $name);
            if (\in_array($required, self::items($root, $name), true)) {
                continue;
            }

            $this->rules->invalid($root);
        }
        foreach (NfvOAuthMetadata::OPTIONAL_LISTS as $name) {
            if ($root->member($name) === null) {
                continue;
            }

            $this->listField($root, $name);
        }
        foreach (NfvOAuthMetadata::FORBID_NONE as $name) {
            if (!\in_array('none', self::items($root, $name), true)) {
                continue;
            }

            $this->rules->invalid($root);
        }
    }

    private function lists(JsonValue $root): void
    {
        $lists = self::LISTS;
        foreach (['id_token', 'userinfo', 'request_object', 'introspection', 'authorization'] as $prefix) {
            foreach (['signing_alg', 'encryption_alg', 'encryption_enc'] as $suffix) {
                $lists[] = $prefix . '_' . $suffix . '_values_supported';
            }
        }
        foreach (['token', 'introspection', 'revocation'] as $prefix) {
            $methods = $prefix . '_endpoint_auth_methods_supported';
            $algs = $prefix . '_endpoint_auth_signing_alg_values_supported';
            $lists[] = $methods;
            $lists[] = $algs;
            if (array_intersect(['private_key_jwt', 'client_secret_jwt'], self::items($root, $methods)) === []) {
                continue;
            }

            $this->requireField($root, $algs);
        }
        foreach ($lists as $name) {
            if ($root->member($name) === null) {
                continue;
            }

            $this->listField($root, $name);
        }
    }

    private function listField(JsonValue $root, string $name): void
    {
        $valid = match ($name) {
            'subject_types_supported' => static fn(string $s): bool => \in_array($s, ['public', 'pairwise'], true),
            'backchannel_token_delivery_modes_supported' => static fn(string $s): bool => \in_array($s, ['poll', 'push', 'ping'], true),
            'bearer_methods_supported' => static fn(string $s): bool => \in_array($s, ['header', 'body', 'query'], true),
            'scopes_supported' => OAuthMetadata::isScopeToken(...),
            'authorization_servers' => $this->issuer(...),
            'protected_resources' => $this->endpoint(...),
            default => self::signingRule($name),
        };
        $this->rules->strings($root, $name, $valid, $name === 'bearer_methods_supported');
    }

    /** @return (callable(string): bool)|null */
    private static function signingRule(string $name): ?callable
    {
        return match ($name) {
            'dpop_signing_alg_values_supported' => self::asymmetric(...),
            'resource_signing_alg_values_supported', 'introspection_signing_alg_values_supported',
            'backchannel_authentication_request_signing_alg_values_supported',
            'token_endpoint_auth_signing_alg_values_supported', 'revocation_endpoint_auth_signing_alg_values_supported',
            'introspection_endpoint_auth_signing_alg_values_supported' => static fn(string $s): bool => $s !== 'none',
            default => null,
        };
    }

    private static function asymmetric(#[SensitiveParameter] string $algorithm): bool
    {
        return $algorithm !== 'none' && !str_starts_with($algorithm, 'HS');
    }

    private function grants(JsonValue $root, bool $openid): void
    {
        $grants = self::items($root, 'grant_types_supported');
        $this->requireField($root, 'response_types_supported');
        if ($openid || $grants === [] || array_diff($grants, [...OAuthMetadata::NON_INTERACTIVE_GRANTS, self::CIBA]) !== []) {
            $this->requireField($root, 'authorization_endpoint');
        }
        $implicit = $grants === ['implicit'] && (!$openid || array_diff(
            self::items($root, 'response_types_supported'),
            ['id_token', 'id_token token', 'token id_token']
        ) === []);
        if (!$implicit) {
            $this->requireField($root, 'token_endpoint');
        }
        if ($openid) {
            $this->requireField($root, 'jwks_uri');
            $this->requireField($root, 'subject_types_supported');
            $this->requireField($root, 'id_token_signing_alg_values_supported');
            $algs = $root->member('id_token_signing_alg_values_supported');
            if ($algs !== null && !\in_array('RS256', self::items($root, 'id_token_signing_alg_values_supported'), true)) {
                $this->rules->invalid($algs);
            }
        }
        $this->ciba($root, \in_array(self::CIBA, $grants, true));
    }

    private function ciba(JsonValue $root, bool $advertised): void
    {
        if (!$advertised && $root->member('backchannel_authentication_endpoint') === null
            && $root->member('backchannel_token_delivery_modes_supported') === null
            && $root->member('backchannel_authentication_request_signing_alg_values_supported') === null
            && $root->member('backchannel_user_code_parameter_supported') === null) {
            return;
        }

        $this->requireField($root, 'backchannel_authentication_endpoint');
        $this->requireField($root, 'backchannel_token_delivery_modes_supported');
    }

    private function dependencies(JsonValue $root): void
    {
        if ($root->member('require_pushed_authorization_requests')?->scalar() === true) {
            $this->requireField($root, 'pushed_authorization_request_endpoint');
        }
        foreach (['frontchannel', 'backchannel'] as $channel) {
            $session = $root->member($channel . '_logout_session_supported');
            if ($session?->scalar() !== true || $root->member($channel . '_logout_supported')?->scalar() === true) {
                continue;
            }

            $this->rules->invalid($session);
        }
        $this->aliases($root);
    }

    private function aliases(JsonValue $root): void
    {
        $aliases = $this->rules->field($root, 'mtls_endpoint_aliases', JsonKind::Object, true);
        foreach ($aliases?->children() ?? [] as $alias) {
            if ($alias->kind === JsonKind::String && $this->endpoint((string) $alias->scalar())) {
                continue;
            }

            $this->rules->invalid($alias);
        }
    }

    private function resource(JsonValue $root): void
    {
        $this->rules->text($root, 'resource', $this->endpoint(...));
        $this->rules->text($root, 'jwks_uri', $this->endpoint(...), true);
        foreach (['tls_client_certificate_bound_access_tokens', 'dpop_bound_access_tokens_required'] as $name) {
            $this->rules->field($root, $name, JsonKind::Boolean, true);
        }
        foreach (['authorization_servers', 'scopes_supported', 'bearer_methods_supported', 'resource_signing_alg_values_supported',
            'authorization_details_types_supported', 'dpop_signing_alg_values_supported'] as $name) {
            if ($root->member($name) === null) {
                continue;
            }

            $this->listField($root, $name);
        }
        foreach ($root->children() as $item) {
            [$base, $tag] = array_pad(explode('#', (string) $item->name(), 2), 2, null);
            if (!\in_array($base, ['resource_name', 'resource_documentation', 'resource_policy_uri', 'resource_tos_uri'], true)) {
                continue;
            }
            $value = (string) $item->scalar();
            if ($item->kind === JsonKind::String && trim($value) !== ''
                && ($tag === null || LanguageTag::valid($tag))
                && ($base === 'resource_name' || $this->rules->url($value, false))) {
                continue;
            }

            $this->rules->invalid($item);
        }
    }

    private function jwtVcIssuer(JsonValue $root): void
    {
        $this->rules->text($root, 'issuer', fn(string $url): bool => $this->issuer($url)
            && preg_match('~/(?:\.{1,2})(?:/|$)~D', $url) === 0);
        if ($root->member('jwks') === null) {
            $this->rules->text($root, 'jwks_uri', $this->endpoint(...));
            return;
        }
        if ($root->member('jwks_uri') !== null) {
            $this->rules->invalid($root);
        }
        $set = $this->rules->field($root, 'jwks', JsonKind::Object);
        if ($set === null) {
            return;
        }
        $keys = new JwkProfile($this->rules);
        foreach ($this->rules->objects($set, 'keys') as $key) {
            $keys->key($key);
        }
    }

    private function endpoint(#[SensitiveParameter] string $value): bool
    {
        return !str_contains($value, '#') && $this->rules->url($value);
    }

    private function issuer(#[SensitiveParameter] string $value): bool
    {
        return !str_contains($value, '?') && $this->endpoint($value);
    }

    private function requireField(JsonValue $root, string $name): void
    {
        if ($root->member($name) !== null) {
            return;
        }

        $this->rules->missing($root, $name);
    }

    /** @return list<string> */
    private static function items(JsonValue $root, string $name): array
    {
        return array_map(static fn(JsonValue $item): string => (string) $item->scalar(), $root->member($name)?->children() ?? []);
    }
}
