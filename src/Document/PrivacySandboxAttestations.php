<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

use Alianet\WellKnown\Http\EndpointUri;
use stdClass;

/** @internal */
final class PrivacySandboxAttestations
{
    public const array TYPES = ['application/json'];

    public static function file(Fields $fields, SizeLimit $limit): RenderedDocument
    {
        $file = DocumentEncoder::file($fields, self::TYPES, $limit);
        $data = JsonObjectFile::decode($fields, $file);
        self::checkMetadata($fields, $data);
        self::checkPolicy($fields, $data->privacy_policy ?? null);
        self::checkPlatforms($fields, $data->platform_attestations ?? null);

        return $file;
    }

    private static function checkMetadata(Fields $fields, stdClass $data): void
    {
        $numbers = ['attestation_parser_version', 'attestation_version', 'issued_seconds_since_epoch', 'expiry_seconds_since_epoch'];
        foreach ($numbers as $name) {
            $number = $data->{$name} ?? null;
            if ((\is_int($number) || \is_string($number)) && preg_match('/\A[0-9]+\z/', (string) $number) === 1) {
                continue;
            }

            $fields->fail('content', 'invalid_number', "Expected an unsigned integer for $name.");
        }
        foreach (['ownership_token', 'enrollment_id'] as $name) {
            if (\is_string($data->{$name} ?? null) && trim($data->{$name}) !== '') {
                continue;
            }

            $fields->fail('content', 'invalid_string', "Expected a non-empty string for $name.");
        }
    }

    private static function checkPolicy(Fields $fields, mixed $policy): void
    {
        if (
            \is_string($policy)
            && EndpointUri::hasAbsoluteUriSyntax($policy)
            && preg_match('~\Ahttps?://~i', $policy) === 1
            && parse_url($policy, \PHP_URL_USER) === null
        ) {
            return;
        }

        $fields->fail('content', 'invalid_policy', 'Expected an HTTP or HTTPS privacy policy URL without credentials.');
    }

    private static function checkPlatforms(Fields $fields, mixed $platforms): void
    {
        if ((!\is_array($platforms) && !$platforms instanceof stdClass) || (array) $platforms === []) {
            $fields->fail('content', 'invalid_platforms', 'Expected a non-empty platform_attestations collection.');
        }
        foreach ((array) $platforms as $platform) {
            if ($platform instanceof stdClass && (array) $platform !== []) {
                continue;
            }

            $fields->fail('content', 'invalid_platform', 'Expected a non-empty platform object.');
        }
    }
}
