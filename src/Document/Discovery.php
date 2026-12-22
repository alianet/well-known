<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

use Alianet\WellKnown\Http\EndpointUri;
use Alianet\WellKnown\Http\Origin;

/** @internal */
final class Discovery
{
    // SHA-256 of files verified against https://github.com/EFForg/dnt-policy/blob/master/dnt-policies.json
    private const array DNT_POLICIES = [
        '1.0' => 'a7368d30d95931c08ae2b7d92a0f69b5044edefc9794ee13d7d02c0bf8626be1',
        '1.0 dos-line-endings' => '54d30403e8808fe351868bca66d4c3e76ee1c0de8a27c5adc0790186fc960a4d',
        '1.0 no-eof-newline' => '21c37d6ed82cdddad9682bd1b781e9c07e4359984fba5971df3c69ed0a64a066',
        '1.0 no-trailing-space' => '5eac0e426c037a54e7d2d29d59ed5bf1b437fa6eda3e29bfeae4e49d97692aea',
        '0.2' => 'bbff35ecb6015e121ed10963b40f6d67be9d937841ae90fe61f9f8355f31e3be',
        '0.1' => 'b1bbe893156ffd90ac5a7724e2829f31c0ba21ae0e697c50429f838799a707da',
        'preliminary' => '4b398e5a686b1c50574372b45304f350599463035c5745bb6d37c1765e3a4a22',
    ];

    public static function url(Fields $fields, string $key): string
    {
        return self::checkedUrl($fields, $key, $fields->string($key));
    }

    public static function identifier(
        Fields $fields,
        string $key,
        ValidationProfile $profile = ValidationProfile::Strict,
    ): string {
        $url = $fields->string($key);
        $path = (string) parse_url($url, \PHP_URL_PATH);
        $origin = Origin::tryFromString(substr($url, 0, \strlen($url) - \strlen($path)));

        if (
            strpbrk($url, '?#') !== false
            || $origin === null
            || ($profile === ValidationProfile::Strict && $origin->scheme !== 'https')
            || \strlen($url) > 2048
            || preg_match('~\A(?:/[a-zA-Z0-9._\~-]+)*/?\z~D', $path) !== 1
            || preg_match('~/(?:\.{1,2}|\.well-known)(?:/|\z)~i', $path) !== 0
        ) {
            $fields->fail(
                $key,
                'invalid_identifier',
                'Expected an identifier with a valid origin and safe path. Strict publication requires HTTPS.',
            );
        }

        return $url;
    }

    public static function catalogAnchor(Fields $fields, ValidationProfile $profile): string
    {
        $anchor = $fields->string('anchor');
        $suffix = Standard::ApiCatalog->path();
        $origin = str_ends_with($anchor, $suffix)
            ? Origin::tryFromString(substr($anchor, 0, -\strlen($suffix)))
            : null;
        if (
            $origin === null
            || ($profile === ValidationProfile::Strict && $origin->scheme !== 'https')
        ) {
            $fields->fail(
                'anchor',
                'invalid_https_url',
                'Expected a well-known API Catalog URL. Strict publication requires HTTPS.',
            );
        }

        return $anchor;
    }

    public static function funding(Fields $fields): string
    {
        $fields->only('url', 'urls');
        if (!$fields->has('urls')) {
            return DocumentEncoder::lines($fields, [self::url($fields, 'url')]);
        }
        if ($fields->has('url')) {
            $fields->fail('urls', 'conflicting_fields', 'Provide either url or urls.');
        }

        $urls = $fields->strings('urls');
        foreach ($urls as $index => $url) {
            self::checkedUrl($fields, "urls.$index", $url);
        }

        return DocumentEncoder::lines($fields, $urls);
    }

    public static function dntPolicy(Fields $fields): string
    {
        $fields->only('content');
        $body = $fields->rawString('content');
        if (
            \strlen($body) > 65536
            || preg_match('/[\x00-\x09\x0b\x0c\x0e-\x1f\x7f]/', $body) !== 0
            || stripos($body, 'PRIVATE KEY-----') !== false
            || !\in_array(hash('sha256', $body), self::DNT_POLICIES, true)
        ) {
            $fields->fail('content', 'invalid_proof', 'Expected a recognized, unmodified EFF DNT policy file.');
        }

        return $body;
    }

    public static function appleProof(Fields $fields): string
    {
        $fields->only('content');
        $body = $fields->rawString('content');
        $hex = trim($body, " \r\n\t");
        if (
            \strlen($body) > 65536
            || \strlen($hex) % 2 !== 0
            || preg_match('/\A[0-9a-f]+\z/i', $hex) !== 1
        ) {
            $fields->fail('content', 'invalid_proof', 'Expected the Apple-issued hexadecimal verification file.');
        }

        $decoded = hex2bin($hex);
        if ($decoded !== false && stripos($decoded, 'PRIVATE KEY-----') !== false) {
            $fields->fail('content', 'invalid_proof', 'Verification files must exclude private key material.');
        }

        return $body;
    }

    /** @return array{origins: non-empty-list<string>} */
    public static function webAuthn(Fields $fields): array
    {
        $fields->only('origins');
        $origins = $fields->strings('origins');
        foreach ($origins as $index => $origin) {
            $parsed = Origin::tryFromString($origin);
            if (
                $parsed !== null
                && $parsed->scheme === 'https'
                && $parsed->isDnsHost()
                && $origin === $parsed->canonical()
            ) {
                continue;
            }

            $fields->fail("origins.$index", 'invalid_origin', 'Expected a canonical HTTPS web origin.');
        }

        return ['origins' => $origins];
    }

    /** @return array{associatedApplications: list<array{applicationId: string}>} */
    public static function microsoft(Fields $fields): array
    {
        $fields->only('associatedApplications');
        $applications = [];
        foreach ($fields->list('associatedApplications') as $index => $value) {
            $app = $fields->record($value, "associatedApplications.$index");
            $app->only('applicationId');
            $id = $app->string('applicationId');
            if (preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i', $id) !== 1) {
                $app->fail('applicationId', 'invalid_application_id', 'Expected an application UUID.');
            }
            $applications[] = ['applicationId' => $id];
        }

        return ['associatedApplications' => $applications];
    }

    /** @return array<string, mixed> */
    public static function links(Fields $fields, ValidationProfile $profile): array
    {
        $fields->only('anchor', 'urls');
        $urls = [];
        foreach ($fields->list('urls') as $index => $value) {
            $item = $fields->record(['href' => $value], "urls.$index");
            $urls[] = ['href' => self::url($item, 'href')];
        }

        return ['linkset' => [['anchor' => self::catalogAnchor($fields, $profile), 'item' => $urls]]];
    }

    /** @return array{links: list<array{rel: string, href: string}>} */
    public static function nodeInfo(Fields $fields, ValidationProfile $profile): array
    {
        $fields->only('urls');
        $links = [];
        foreach ($fields->list('urls') as $index => $value) {
            $item = $fields->record(['href' => $value], "urls.$index");
            $url = $item->string('href');
            preg_match('~\Ahttps?://[^/?#]+~i', $url, $authority);
            $origin = Origin::tryFromString($authority[0] ?? '');
            if ($origin === null || !EndpointUri::hasAbsoluteUriSyntax($url) || str_contains($url, '#')) {
                $item->fail('href', 'invalid_https_url', 'Expected an absolute HTTP(S) URL without credentials or a fragment.');
            }

            if ($origin->scheme === 'http') {
                $message = 'Strict NodeInfo publication requires HTTPS schema URLs.';
                if ($profile === ValidationProfile::Strict) {
                    $item->fail('href', 'invalid_https_url', $message);
                }
                $fields->warn("urls.$index.href", 'invalid_https_url', $message);
            }

            $links[] = ['rel' => 'http://nodeinfo.diaspora.software/ns/schema/2.1', 'href' => $url];
        }

        return ['links' => $links];
    }

    private static function checkedUrl(Fields $fields, string $key, string $url): string
    {
        if (!EndpointUri::isHttpsDnsDocumentUrl($url)) {
            $fields->fail($key, 'invalid_https_url', 'Expected an HTTPS URL without user information or a fragment.');
        }

        return $url;
    }
}
