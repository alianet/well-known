<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

use Alianet\WellKnown\Http\EndpointUri;
use Alianet\WellKnown\Http\Origin;
use LogicException;

/** @internal */
final class Discovery
{
    public static function encode(Standard $standard, Fields $fields, ValidationProfile $profile): string
    {
        $encoded = match ($standard) {
            Standard::Funding => self::funding($fields),
            Standard::Atproto => Atproto::encode($fields),
            Standard::AppleMerchant, Standard::AppleMerchantTxt => self::appleProof($fields),
            Standard::MatrixClient => MatrixClient::encode($fields, $profile),
            Standard::MatrixServer => MatrixServer::encode($fields),
            default => null,
        };
        return $encoded ?? self::encodeJson($standard, $fields, $profile);
    }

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

    private static function encodeJson(Standard $standard, Fields $fields, ValidationProfile $profile): string
    {
        $data = $standard === Standard::TdmRep ? TdmRep::data($fields) : self::jsonData($standard, $fields, $profile);
        $body = json_encode($data, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE) . "\n";
        if ($standard === Standard::AgentCard && stripos($body, 'PRIVATE KEY-----') !== false) {
            $fields->fail('', 'private_key', 'Agent Cards must exclude private key material.');
        }
        if (\strlen($body) > 262144) {
            $fields->fail('', 'document_too_large', 'The discovery document exceeds 256 KiB.');
        }

        return $body;
    }

    /** @return array<string, mixed> */
    private static function jsonData(Standard $standard, Fields $fields, ValidationProfile $profile): array
    {
        return match ($standard) {
            Standard::OAuthServer, Standard::OAuthResource, Standard::OpenId
                => OAuthMetadata::data($standard, $fields, $profile),
            Standard::Jwks => PublicKeys::data($fields),
            Standard::WebAuthn => self::webAuthn($fields),
            Standard::Microsoft => self::microsoft($fields),
            Standard::ApiCatalog, Standard::NodeInfo => self::links($standard, $fields, $profile),
            Standard::AgentCard => AgentCard::data($fields),
            default => throw new LogicException('Expected a discovery standard.'),
        };
    }

    private static function checkedUrl(Fields $fields, string $key, string $url): string
    {
        if (!EndpointUri::isHttpsDnsDocumentUrl($url)) {
            $fields->fail($key, 'invalid_https_url', 'Expected an HTTPS URL without user information or a fragment.');
        }

        return $url;
    }

    private static function funding(Fields $fields): string
    {
        $fields->only('url', 'urls');
        if (!$fields->has('urls')) {
            return self::url($fields, 'url') . "\n";
        }
        if ($fields->has('url')) {
            $fields->fail('urls', 'conflicting_fields', 'Provide either url or urls.');
        }

        $urls = $fields->strings('urls');
        foreach ($urls as $index => $url) {
            self::checkedUrl($fields, "urls.$index", $url);
        }

        return implode("\n", $urls) . "\n";
    }

    private static function appleProof(Fields $fields): string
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
    private static function webAuthn(Fields $fields): array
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
    private static function microsoft(Fields $fields): array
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
    private static function links(Standard $standard, Fields $fields, ValidationProfile $profile): array
    {
        if ($standard === Standard::NodeInfo) {
            return self::nodeInfo($fields, $profile);
        }

        $fields->only('anchor', 'urls');
        $urls = [];
        foreach ($fields->list('urls') as $index => $value) {
            $item = $fields->record(['href' => $value], "urls.$index");
            $urls[] = ['href' => self::url($item, 'href')];
        }

        return ['linkset' => [['anchor' => self::catalogAnchor($fields, $profile), 'item' => $urls]]];
    }

    /** @return array{links: list<array{rel: string, href: string}>} */
    private static function nodeInfo(Fields $fields, ValidationProfile $profile): array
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
}
