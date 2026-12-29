<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

use Alianet\WellKnown\Http\EndpointUri;
use Alianet\WellKnown\Http\Origin;
use SensitiveParameter;

/** @internal */
final class AssetLinks
{
    public const string ANDROID_PACKAGE = '/^[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*)+$/iD';
    public const string SHA256_FINGERPRINT = '/^(?:[0-9a-f]{2}:){31}[0-9a-f]{2}$/iD';

    /** @return non-empty-list<array<string, mixed>> */
    public static function data(#[SensitiveParameter] Fields $fields): array
    {
        $fields->only('statements');
        $statements = [];
        foreach ($fields->list('statements') as $index => $value) {
            $statement = $fields->record($value, "statements.$index");
            $statement->only('relation', 'target');
            $relations = $statement->strings('relation', '~^[a-z_]+/[a-z0-9_.]+$~D');
            $target = $statement->object('target');
            $statements[] = [
                'relation' => $relations,
                'target' => match ($target->string('namespace')) {
                    'android_app' => self::androidTarget($target),
                    'web' => self::webTarget($target),
                    default => $target->fail(
                        'namespace',
                        'unsupported_namespace',
                        'Expected an Android or web target.',
                    ),
                },
            ];
        }

        return $statements;
    }

    public static function siteError(#[SensitiveParameter] string $site): ?string
    {
        $origin = Origin::tryFromString($site);
        if ($origin === null || !str_contains($origin->host, '.') || !EndpointUri::dnsHost($origin->host)) {
            return 'Expected an HTTP or HTTPS origin with a fully qualified hostname.';
        }

        $defaultPort = $origin->scheme === 'https' ? 443 : 80;

        return $origin->port === $defaultPort && str_ends_with($site, ':' . $defaultPort)
            ? 'Omit the default port from a web target.' : null;
    }

    /** @return array{namespace: string, package_name: string, sha256_cert_fingerprints: list<string>} */
    private static function androidTarget(#[SensitiveParameter] Fields $target): array
    {
        $target->only('namespace', 'package_name', 'sha256_cert_fingerprints');
        $package = $target->string('package_name');
        if (preg_match(self::ANDROID_PACKAGE, $package) !== 1) {
            $target->fail('package_name', 'invalid_package', 'Invalid Android application ID.');
        }

        $fingerprints = $target->strings('sha256_cert_fingerprints', self::SHA256_FINGERPRINT);
        return [
            'namespace' => 'android_app',
            'package_name' => $package,
            'sha256_cert_fingerprints' => array_map(strtoupper(...), $fingerprints),
        ];
    }

    /** @return array{namespace: string, site: string} */
    private static function webTarget(#[SensitiveParameter] Fields $target): array
    {
        $target->only('namespace', 'site');
        $site = $target->string('site');
        $error = self::siteError($site);
        if ($error !== null) {
            $target->fail('site', 'invalid_site', $error);
        }

        return ['namespace' => 'web', 'site' => $site];
    }
}
