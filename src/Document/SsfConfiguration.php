<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

use Alianet\WellKnown\Http\EndpointUri;
use Alianet\WellKnown\Http\Origin;

/** @internal */
final class SsfConfiguration
{
    public const array ENDPOINTS = [
        'jwks_uri', 'configuration_endpoint', 'status_endpoint', 'add_subject_endpoint',
        'remove_subject_endpoint', 'verification_endpoint',
    ];
    public const string VERSION = '/^1_0(?:-ID[1-9][0-9]*)?$/D';
    public const string METHOD = '/^urn:ietf:rfc:893[56]$/D';
    public const string SCHEME = '~^urn:[a-z0-9][a-z0-9-]{0,30}[a-z0-9]:[^/?#][^?#]*$~iD';

    public static function endpoint(string $url): bool
    {
        return preg_match('~^https://[^/?#]+~i', $url, $parts) === 1
            && Origin::tryFromString($parts[0]) !== null
            && !str_contains($url, '#')
            && EndpointUri::hasAbsoluteUriSyntax($url);
    }

    /** @return array<string, mixed> */
    public static function data(Fields $fields, ValidationProfile $profile): array
    {
        $fields->only(
            'issuer',
            'spec_version',
            'delivery_methods_supported',
            'critical_subject_members',
            'authorization_schemes',
            'default_subjects',
            ...self::ENDPOINTS,
        );
        $issuer = Discovery::identifier($fields, 'issuer', $profile);
        if (strncasecmp($issuer, 'http://', 7) === 0) {
            $fields->warn('issuer', 'invalid_identifier', 'SSF requires an HTTPS issuer.');
        }
        $data = ['issuer' => $issuer];
        if ($fields->has('spec_version')) {
            $data['spec_version'] = $fields->string('spec_version', self::VERSION);
        }
        foreach (self::ENDPOINTS as $key) {
            if (!$fields->has($key)) {
                continue;
            }
            $url = $fields->string($key);
            if (!self::endpoint($url)) {
                $fields->fail($key, 'invalid_https_url', 'Expected an HTTPS URL without credentials or a fragment.');
            }
            $data[$key] = $url;
        }
        if ($fields->has('default_subjects')) {
            $data['default_subjects'] = $fields->string('default_subjects', '/^(ALL|NONE)$/D');
        }

        return $data + self::lists($fields);
    }

    /** @return array<string, mixed> */
    private static function lists(Fields $fields): array
    {
        $data = [];
        foreach (['delivery_methods_supported' => self::METHOD, 'critical_subject_members' => null] as $key => $pattern) {
            if (!$fields->has($key) || $fields->map($key) === []) {
                continue;
            }
            $data[$key] = $fields->strings($key, $pattern);
        }
        if ($fields->has('authorization_schemes') && $fields->map('authorization_schemes') !== []) {
            foreach ($fields->list('authorization_schemes') as $index => $value) {
                $scheme = $fields->record($value, "authorization_schemes.$index");
                $scheme->only('spec_urn');
                $urn = $scheme->string('spec_urn', self::SCHEME);
                if (!EndpointUri::hasAbsoluteUriSyntax($urn)) {
                    $scheme->fail('spec_urn', 'invalid_uri', 'Expected a protocol URN.');
                }
                $data['authorization_schemes'][] = ['spec_urn' => $urn];
            }
        }

        return $data;
    }
}
