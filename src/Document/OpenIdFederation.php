<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

use Alianet\WellKnown\Http\EndpointUri;
use Alianet\WellKnown\Http\Origin;
use Alianet\WellKnown\Wire\JsonParser;
use Alianet\WellKnown\Wire\JsonProfile;
use Alianet\WellKnown\Wire\Model\JsonKind;
use Alianet\WellKnown\Wire\Model\JsonValue;
use Alianet\WellKnown\Wire\ParseContext;
use DateTimeImmutable;
use SensitiveParameter;

/** @internal Structural publication checks. The operator verifies the signature. */
final class OpenIdFederation
{
    public static function encode(Fields $fields, ValidationProfile $profile, ?DateTimeImmutable $now): string
    {
        $claims = self::claims($fields);
        if (strncasecmp($claims->string('iss'), 'http://', 7) === 0) {
            if ($profile === ValidationProfile::Strict) {
                $fields->fail('content', 'invalid_origin', 'Federation requires HTTPS.');
            }
            $fields->warn('content', 'invalid_origin', 'HTTP federation is for local testing only.');
        }
        self::entity($claims, $profile);
        $time = ($now ?? new DateTimeImmutable())->getTimestamp();
        if ($claims->int('iat') >= $time || $claims->int('iat') >= $claims->int('exp')) {
            $fields->fail('content', 'invalid_issue_time', 'Expected issuance before the current time and expiration.');
        }
        if ($claims->int('exp') <= $time) {
            $fields->fail('content', 'expired', 'The Entity Configuration has expired.');
        }

        return $fields->rawString('content');
    }

    public static function identifier(Fields $fields, ValidationProfile $profile): string
    {
        return self::entity(self::claims($fields), $profile);
    }

    public static function expiresAt(Fields $fields): DateTimeImmutable
    {
        return (new DateTimeImmutable())->setTimestamp(self::claims($fields)->int('exp'));
    }

    private static function entity(Fields $claims, ValidationProfile $profile): string
    {
        $id = Discovery::identifier($claims, 'iss', $profile);
        if ($id !== $claims->string('sub')) {
            $claims->fail('iss', 'invalid_entity', 'Expected identical entity identifiers.');
        }

        return $id;
    }

    private static function claims(Fields $fields): Fields
    {
        $fields->only('content');
        $token = $fields->rawString('content');
        if (\strlen($token) > 65536 || substr_count($token, '.') !== 2) {
            $fields->fail('content', 'invalid_jwt', 'Expected a compact signed JWT of at most 64 KiB.');
        }
        [$protected, $payload, $signature] = explode('.', $token);
        if ($signature === '' || PublicKeys::decode($signature) === null) {
            $fields->fail('content', 'invalid_signature', 'Expected a base64url signature.');
        }

        try {
            $header = self::part($fields, $protected);
            $header->only('alg', 'typ', 'kid');
            $header->string('typ', '/^entity-statement\+jwt$/D');
            $alg = $header->string('alg', '/^(?:EdDSA|Ed25519|Ed448|(?:ES|RS|PS)(?:256|384|512))$/D');
            $claims = self::part($fields, $payload);
            foreach (['crit', 'constraints', 'metadata_policy', 'metadata_policy_crit', 'source_endpoint', 'aud'] as $name) {
                if (!$claims->has($name)) {
                    continue;
                }

                $fields->fail('content', 'unsupported_claim', 'Unsupported Entity Configuration claim.');
            }
            self::keys($claims, $header->string('kid'), $alg);

            return $claims;
        } catch (InvalidDocument $error) {
            // Fixed diagnostics use this exact path. Never propagate paths derived from untrusted JWT member names.
            if ($error->issue->path === 'content') {
                throw $error;
            }

            $fields->fail('content', 'invalid_jwt', 'Invalid Entity Configuration header, claims or public keys.');
        }
    }

    private static function keys(Fields $claims, string $kid, string $alg): void
    {
        $ids = [];
        foreach (PublicKeys::data($claims->object('jwks'))['keys'] as $key) {
            $id = $key['kid'] ?? null;
            if ($id === null || isset($ids[$id]) || ($key['use'] ?? 'sig') !== 'sig') {
                $claims->fail('jwks', 'invalid_key', 'Expected signing keys with unique identifiers.');
            }
            $ids[$id] = $key;
        }
        $key = $ids[$kid] ?? null;
        if ($key !== null && self::matches($key, $alg)) {
            return;
        }

        $claims->fail('jwks', 'missing_key', 'Expected a matching signing key.');
    }

    /** @param array<string, string> $key */
    private static function matches(array $key, string $alg): bool
    {
        if (($key['alg'] ?? $alg) !== $alg) {
            return false;
        }

        return match ($key['kty']) {
            'RSA' => \in_array(substr($alg, 0, 2), ['RS', 'PS'], true),
            'EC' => $alg === ['P-256' => 'ES256', 'P-384' => 'ES384', 'P-521' => 'ES512'][$key['crv']],
            default => str_starts_with($key['crv'], 'Ed') && ($alg === 'EdDSA' || $alg === $key['crv']),
        };
    }

    private static function hints(Fields $fields, JsonValue $hints): void
    {
        if ($hints->kind !== JsonKind::Array || $hints->children() === []) {
            $fields->fail('content', 'invalid_hints', 'Expected a non-empty array of entity identifiers.');
        }
        foreach ($hints->children() as $hint) {
            $id = $hint->scalar();
            if ($hint->kind === JsonKind::String && \is_string($id) && self::entityIdentifier($id)) {
                continue;
            }

            $fields->fail('content', 'invalid_hints', 'Expected a superior entity identifier.');
        }
    }

    private static function entityIdentifier(#[SensitiveParameter] string $id): bool
    {
        return preg_match('~\Ahttps://[^/?#]+~i', $id, $authority) === 1
            && Origin::tryFromString($authority[0]) !== null
            && strpbrk($id, '?#') === false
            && EndpointUri::hasAbsoluteUriSyntax($id);
    }

    private static function metadata(Fields $fields, JsonValue $metadata): void
    {
        if ($metadata->kind !== JsonKind::Object) {
            $fields->fail('content', 'invalid_metadata', 'Expected a metadata object.');
        }
        foreach ($metadata->children() as $type) {
            if ($type->kind !== JsonKind::Object) {
                $fields->fail('content', 'invalid_metadata', 'Expected an object for each entity type.');
            }
            foreach ($type->children() as $parameter) {
                if ($parameter->kind !== JsonKind::Null) {
                    continue;
                }

                $fields->fail('content', 'invalid_metadata', 'Metadata parameters cannot be null.');
            }
        }
    }

    private static function trustMarks(Fields $fields, JsonValue $marks): void
    {
        if ($marks->kind !== JsonKind::Array) {
            $fields->fail('content', 'invalid_marks', 'Expected an array of trust marks.');
        }
        foreach ($marks->children() as $mark) {
            foreach (['trust_mark_type', 'trust_mark'] as $name) {
                $member = $mark->member($name);
                $value = $member?->scalar();
                if ($member?->kind === JsonKind::String && \is_string($value) && trim($value) !== '') {
                    continue;
                }

                $fields->fail('content', 'invalid_marks', 'Expected a trust mark type and token.');
            }
        }
    }

    private static function optionalClaims(Fields $fields, JsonValue $root): void
    {
        // Preserve the distinction between empty objects and arrays before associative decoding.
        foreach ($root->children() as $claim) {
            match ($claim->name()) {
                'authority_hints', 'trust_anchor_hints' => self::hints($fields, $claim),
                'metadata' => self::metadata($fields, $claim),
                'trust_marks' => self::trustMarks($fields, $claim),
                default => null,
            };
        }
    }

    private static function part(Fields $fields, #[SensitiveParameter] string $part): Fields
    {
        $json = PublicKeys::decode($part);
        $root = $json === null ? null : (new JsonParser())->parse($json, new ParseContext())->value();
        if ($json === null || $root === null || JsonProfile::containsPrivateMaterial($root)) {
            $fields->fail('content', 'invalid_json', 'Expected public, unambiguous JSON.');
        }

        self::optionalClaims($fields, $root);
        $keys = $root->member('jwks')?->member('keys');
        if ($keys !== null && $keys->kind !== JsonKind::Array) {
            $fields->fail('content', 'invalid_keys', 'Expected a JSON array of keys.');
        }

        return $fields->record(json_decode($json, true), 'content');
    }
}
