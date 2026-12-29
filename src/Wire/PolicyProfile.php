<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Wire;

use Alianet\WellKnown\Http\EndpointUri;
use Alianet\WellKnown\Http\Origin;
use Alianet\WellKnown\Wire\Model\JsonKind;
use Alianet\WellKnown\Wire\Model\JsonValue;
use SensitiveParameter;

/** @internal Protocol-specific assessment using the shared JSON diagnostics. */
final readonly class PolicyProfile
{
    public function __construct(private JsonProfile $rules) {}

    public function opportunistic(#[SensitiveParameter] JsonValue $root): void
    {
        $seen = [];
        foreach ($root->children() as $node) {
            $origin = Origin::tryFromString((string) $node->scalar());
            if ($origin?->scheme !== 'http' || isset($seen[$origin->key()]) || preg_match('/(?:^|\.)xn--/', $origin->host) === 1) {
                $this->rules->invalid($node);
                continue;
            }
            $seen[$origin->key()] = true;
        }
        if ($seen !== []) {
            return;
        }

        $this->rules->invalid($root);
    }

    public function tdm(#[SensitiveParameter] JsonValue $root): void
    {
        foreach ($this->rules->objects($root, empty: true) as $rule) {
            $this->rules->text($rule, 'location', static fn(string $v): bool => str_starts_with($v, '/') && !str_starts_with($v, '//')
                && !str_contains(substr($v, 0, -1), '$') && strpbrk($v, '?#[]') === false
                && EndpointUri::hasAbsoluteUriSyntax('https://example.invalid' . $v));
            $reservation = $this->rules->field($rule, 'tdm-reservation', JsonKind::Number);
            if ($reservation !== null && !\in_array($reservation->scalar(), ['0', '1'], true)) {
                $this->rules->invalid($reservation);
            }
            $this->rules->text($rule, 'tdm-policy', fn(string $v): bool => $this->rules->url($v, false), true);
        }
    }

    public function traffic(#[SensitiveParameter] JsonValue $root): void
    {
        foreach ($this->rules->objects($root, empty: true) as $entry) {
            $this->rules->text($entry, 'user_agent');
            $this->rules->field($entry, 'disallow', JsonKind::Boolean, true);
            $fraction = $this->rules->field($entry, 'fraction', JsonKind::Number, true);
            if ($fraction === null || self::unitInterval((string) $fraction->scalar())) {
                continue;
            }

            $this->rules->invalid($fraction);
        }
    }

    private static function unitInterval(#[SensitiveParameter] string $number): bool
    {
        [$mantissa, $exponent] = explode('e', strtolower($number), 2) + [1 => '0'];
        $digits = ltrim(str_replace('.', '', $mantissa), '0');
        if ($digits === '') {
            return true;
        }
        if ($digits[0] === '-') {
            return trim(substr($digits, 1), '0') === '';
        }
        $point = strpos($mantissa, '.');
        $scale = $point === false ? 0 : \strlen($mantissa) - $point - 1;
        $order = \strlen($digits) - $scale - 1;

        return (int) $exponent < -$order || ((int) $exponent === -$order && rtrim($digits, '0') === '1');
    }
}
