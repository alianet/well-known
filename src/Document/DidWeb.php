<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

use Alianet\WellKnown\Http\Origin;
use SensitiveParameter;

/** @internal */
final class DidWeb
{
    public const array RELATIONSHIPS = [
        'authentication',
        'assertionMethod',
        'keyAgreement',
        'capabilityInvocation',
        'capabilityDelegation',
    ];
    private const array LOCAL_SUFFIXES = [
        'alt',
        'arpa',
        'example',
        'internal',
        'invalid',
        'local',
        'localhost',
        'onion',
        'test',
    ];

    /** DNS authority only; decode the port separator once, never the hostname. */
    public static function authorityOrigin(#[SensitiveParameter] string $authority): ?Origin
    {
        $origin = Origin::tryFromString('https://' . str_ireplace('%3A', ':', $authority));

        return $origin?->isDnsHost() === true ? $origin : null;
    }

    public static function productionOrigin(Origin $origin): bool
    {
        $labels = explode('.', $origin->host);

        return $origin->scheme === 'https'
            && $origin->isQualifiedDnsHost()
            && !\in_array(end($labels), self::LOCAL_SUFFIXES, true);
    }

    public static function validatePublication(Fields $fields, Origin $origin): void
    {
        $id = self::identifier($fields);
        $hostId = 'did:web:' . $origin->host;
        $portId = $hostId . '%3A' . $origin->port;
        $defaultPort = $origin->scheme === 'https' ? 443 : 80;
        if ($id === $portId || ($origin->port === $defaultPort && $id === $hostId)) {
            return;
        }

        $fields->fail('id', 'origin_mismatch', 'The DID must match the publication hostname and effective port.');
    }

    /** @return array<string, mixed> */
    public static function data(Fields $fields): array
    {
        $fields->only('id', 'verificationMethod', ...self::RELATIONSHIPS);
        $id = self::identifier($fields);
        $document = ['id' => $id];
        $methodIds = [];
        if ($fields->has('verificationMethod')) {
            [$methods, $methodIds] = self::verificationMethods($fields, $id);
            $document['verificationMethod'] = $methods;
        }

        foreach (self::RELATIONSHIPS as $relationship) {
            if (!$fields->has($relationship)) {
                continue;
            }

            $references = $fields->strings($relationship);
            $seen = [];
            foreach ($references as $index => $reference) {
                if (!isset($methodIds[$reference]) || isset($seen[$reference])) {
                    $fields->fail(
                        "$relationship.$index",
                        'invalid_method_reference',
                        'Expected a unique exact reference to a declared verification method.',
                    );
                }

                $seen[$reference] = true;
            }

            $document[$relationship] = $references;
        }

        return $document;
    }

    private static function identifier(Fields $fields): string
    {
        $id = $fields->string('id');
        if (preg_match('/\Adid:web:([a-z0-9.-]+)(?:%3A([1-9][0-9]{0,4}))?\z/', $id) === 1
            && self::authorityOrigin(substr($id, \strlen('did:web:'))) !== null) {
            return $id;
        }

        $fields->fail('id', 'invalid_did', 'Expected a canonical hostname-level did:web identifier.');
    }

    /** @return array{list<array<string, mixed>>, array<string, true>} */
    private static function verificationMethods(Fields $fields, string $id): array
    {
        $methodIds = [];
        $methods = [];
        foreach ($fields->list('verificationMethod') as $index => $value) {
            $method = $fields->record($value, "verificationMethod.$index");
            $method->only('id', 'type', 'controller', 'publicKeyJwk');
            $methodId = $method->string('id');
            if (
                !str_starts_with($methodId, $id . '#')
                || preg_match('/\A[A-Za-z0-9._~-]+\z/', substr($methodId, \strlen($id) + 1)) !== 1
                || isset($methodIds[$methodId])
            ) {
                $method->fail('id', 'invalid_method_id', 'Expected a unique absolute DID URL with a key fragment.');
            }

            $method->string('type', '/\AJsonWebKey2020\z/');
            if ($method->string('controller') !== $id) {
                $method->fail('controller', 'id_mismatch', 'The controller must equal the document DID.');
            }

            $methodIds[$methodId] = true;
            $methods[] = [
                'id' => $methodId,
                'type' => 'JsonWebKey2020',
                'controller' => $id,
                'publicKeyJwk' => PublicKeys::key($method->object('publicKeyJwk')),
            ];
        }

        return [$methods, $methodIds];
    }
}
