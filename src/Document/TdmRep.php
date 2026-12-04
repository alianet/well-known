<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

use Alianet\WellKnown\Http\EndpointUri;
use Alianet\WellKnown\Http\Origin;

/** @internal */
final class TdmRep
{
    /** @return list<array{location: string, 'tdm-reservation': int, 'tdm-policy'?: string}> */
    public static function data(Fields $fields): array
    {
        $fields->only('rules');
        $rules = $fields->map('rules');
        if (!array_is_list($rules)) {
            $fields->fail('rules', 'list_required', 'Expected an ordered list of TDM rules.');
        }

        $result = [];
        foreach ($rules as $index => $value) {
            $rule = $fields->record($value, "rules.$index");
            $rule->only('location', 'tdm-reservation', 'tdm-policy');
            $location = $rule->string('location');
            if (
                str_starts_with($location, '//')
                || str_contains(substr($location, 0, -1), '$')
                || strpbrk($location, '?#[]') !== false
                || !str_starts_with($location, '/')
                || !EndpointUri::hasAbsoluteUriSyntax('https://example.invalid' . $location)
            ) {
                $rule->fail('location', 'invalid_location', 'Expected a root-relative TDM path pattern.');
            }

            $reservation = $rule->int('tdm-reservation');
            if ($reservation !== 0 && $reservation !== 1) {
                $rule->fail('tdm-reservation', 'invalid_reservation', 'Expected TDM reservation 0 or 1.');
            }

            $data = ['location' => $location, 'tdm-reservation' => $reservation];
            if ($rule->has('tdm-policy')) {
                $url = $rule->string('tdm-policy');
                preg_match('~\Ahttps?://[^/?#]+~i', $url, $authority);
                if (Origin::tryFromString($authority[0] ?? '') === null || !EndpointUri::hasAbsoluteUriSyntax($url)) {
                    $rule->fail('tdm-policy', 'invalid_policy_url', 'Expected an absolute HTTP(S) URL without credentials.');
                }
                $data['tdm-policy'] = $url;
            }

            $result[] = $data;
        }

        return $result;
    }
}
