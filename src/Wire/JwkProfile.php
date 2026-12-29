<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Wire;

use Alianet\WellKnown\Document\PublicKeys;
use Alianet\WellKnown\Wire\Model\JsonKind;
use Alianet\WellKnown\Wire\Model\JsonValue;
use SensitiveParameter;

/** @internal */
final readonly class JwkProfile
{
    private const array PARAMETERS = [
        'RSA' => ['n', 'e'], 'OKP' => ['x'], 'EC' => ['x', 'y'], 'AKP' => ['pub'],
    ];

    public function __construct(private JsonProfile $rules, private Base58Budget $budget = new Base58Budget()) {}

    /** Inspect extensions too, including unknown key types and embedded methods. */
    public function guard(JsonValue $node): void
    {
        if ($node->member('kty') !== null || $node->name() === 'publicKeyJwk') {
            $this->privateMembers($node);
        }
        foreach ($node->children() as $child) {
            $name = (string) $child->name();
            if (preg_match('/^(?:private|secret|symmetric)[_-]?key/i', $name) === 1
                || self::pemMarker($name) || self::pemMarker((string) $child->scalar())) {
                $this->rules->invalid($child, ParseCode::PrivateKey);
            }
            if ($name === 'publicKeyMultibase') {
                $this->multibase($child);
            }
            $this->guard($child);
        }
    }

    public function key(JsonValue $key): void
    {
        $type = $this->rules->text($key, 'kty');
        if ($type === null || $type === 'oct') {
            return;
        }
        if (!isset(self::PARAMETERS[$type])) {
            $this->rules->unsupported($key, ParseCode::UnsupportedKeyType);
            return;
        }
        foreach (self::PARAMETERS[$type] as $name) {
            $this->rules->text($key, $name, static fn(string $s): bool => PublicKeys::decode($s) !== null);
        }
        if ($type === 'EC' || $type === 'OKP') {
            $curve = $this->rules->text($key, 'crv');
            $supported = $type === 'EC' ? ['P-256', 'P-384', 'P-521', 'secp256k1'] : ['Ed25519', 'Ed448', 'X25519', 'X448'];
            if ($curve !== null && !\in_array($curve, $supported, true)) {
                $this->rules->unsupported($key, ParseCode::UnsupportedKeyType);
            }
        }
        $alg = $this->rules->text($key, 'alg', optional: $type !== 'AKP');
        if ($type === 'AKP' && $alg !== null && !\in_array($alg, ['ML-DSA-44', 'ML-DSA-65', 'ML-DSA-87'], true)) {
            $this->rules->unsupported($key, ParseCode::UnsupportedKeyType);
        }
        $this->rules->text($key, 'kid', optional: true);
        $this->operations($key);
        $this->metadata($key);
    }

    private static function pemMarker(#[SensitiveParameter] string $text): bool
    {
        return stripos($text, 'PRIVATE KEY-----') !== false;
    }

    private function privateMembers(JsonValue $node): void
    {
        if ($node->member('kty')?->scalar() === 'oct' || $node->member('k') !== null) {
            $this->rules->invalid($node, ParseCode::SymmetricKey);
        }
        foreach (['d', 'p', 'q', 'dp', 'dq', 'qi', 'oth', 'priv'] as $name) {
            if ($node->member($name) !== null) {
                $this->rules->invalid($node, ParseCode::PrivateKey);
                break;
            }
        }
    }

    private function multibase(JsonValue $node): void
    {
        $text = (string) $node->scalar();
        if ($node->kind !== JsonKind::String || $text === '') {
            $this->rules->invalid($node);
            return;
        }
        if (!str_starts_with($text, 'z') || \strlen($text) > Base58::MAX_TEXT) {
            $this->rules->unsupported($node, ParseCode::UnsupportedKeyType);
            return;
        }

        if ($this->budget->exceeded()) {
            return;
        }

        $this->codec($node, $text);
    }

    private function codec(JsonValue $node, #[SensitiveParameter] string $text): void
    {
        $bytes = Base58::decode($text, $this->budget);
        if ($this->budget->exceeded()) {
            $this->rules->limit($node);
        } elseif ($bytes === null || $bytes === '' || $bytes[0] === "\x00") {
            $this->rules->invalid($node);
        } else {
            $this->prefix($node, $bytes);
        }
    }

    private function prefix(JsonValue $node, #[SensitiveParameter] string $bytes): void
    {
        $length = MultikeyFormat::prefixLength($bytes);
        if ($length === null) {
            $this->rules->invalid($node);
            return;
        }
        // Only two-byte codes are supported; never shift an untrusted varint
        // into a native integer. Longer canonical codes remain unsupported.
        if ($length !== 2) {
            $this->rules->unsupported($node, ParseCode::UnsupportedKeyType);
            return;
        }
        $codec = (\ord($bytes[0]) & 127) | (\ord($bytes[1]) << 7);
        if (\ord($bytes[1]) === 0x26 && !\in_array($codec, [0x130c, 0x130d], true)) {
            $this->rules->invalid($node, ParseCode::PrivateKey);
            return;
        }
        $valid = MultikeyFormat::valid($codec, substr($bytes, $length));
        if ($valid === null) {
            $this->rules->unsupported($node, ParseCode::UnsupportedKeyType);
        } elseif (!$valid) {
            $this->rules->invalid($node);
        }
    }

    private function operations(JsonValue $key): void
    {
        $use = $this->rules->text($key, 'use', optional: true);
        $operations = $key->member('key_ops');
        if ($operations === null) {
            return;
        }
        $this->rules->strings($key, 'key_ops', empty: true);
        $seen = [];
        foreach ($operations->children() as $item) {
            $op = (string) $item->scalar();
            $purpose = match ($op) {
                'sign', 'verify' => 'sig',
                'encrypt', 'decrypt', 'wrapKey', 'unwrapKey', 'deriveKey', 'deriveBits' => 'enc',
                default => null,
            };
            if (isset($seen[$op]) || ($use !== null && $purpose !== null && $use !== $purpose)) {
                $this->rules->invalid($item);
            }
            $seen[$op] = true;
        }
    }

    private function metadata(JsonValue $key): void
    {
        $this->rules->field($key, 'ext', JsonKind::Boolean, true);
        foreach (['iat', 'nbf', 'exp'] as $field) {
            $this->rules->field($key, $field, JsonKind::Number, true);
        }
        $revoked = $this->rules->field($key, 'revoked', JsonKind::Object, true);
        if ($revoked !== null) {
            $this->rules->field($revoked, 'revoked_at', JsonKind::Number);
            $this->rules->text($revoked, 'reason', optional: true);
        }
        $this->rules->text($key, 'x5u', $this->rules->url(...), true);
        foreach (['x5t' => 20, 'x5t#S256' => 32] as $name => $length) {
            $this->rules->text($key, $name, static fn(string $s): bool => \strlen((string) PublicKeys::decode($s)) === $length, true);
        }
        if ($key->member('x5c') === null) {
            return;
        }

        $this->rules->strings($key, 'x5c', static function (#[SensitiveParameter] string $s): bool {
            $bytes = base64_decode($s, true);

            return $bytes !== false && base64_encode($bytes) === $s;
        });
    }
}
