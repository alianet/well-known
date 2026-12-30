<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Document;

use Alianet\WellKnown\Http\EndpointUri;
use Alianet\WellKnown\Http\Origin;
use Alianet\WellKnown\Wire\JsonParser;
use Alianet\WellKnown\Wire\ParseContext;
use DateTimeImmutable;
use Generator;
use LogicException;
use SensitiveParameter;

/** @internal Structural publication checks only. The operator supplies signed credentials. */
final class DidConfiguration
{
    private const string CONTEXT = 'https://identity.foundation/.well-known/did-configuration/v1';
    private const string DID = '/^did:[a-z0-9]+:(?:[a-zA-Z0-9._:-]|%[0-9a-fA-F]{2})+(?<!:)$/D';

    /** @return array<string, mixed> */
    public static function data(Fields $fields, ValidationProfile $profile, ?DateTimeImmutable $now): array
    {
        $data = self::structure($fields, $profile);
        $now ??= new DateTimeImmutable();
        foreach (self::entries($fields) as [$vc]) {
            self::current($vc, $now);
        }

        return $data;
    }

    /**
     * Clock-independent checks shared with the offline reader.
     *
     * @return array<string, mixed>
     */
    public static function structure(Fields $fields, ValidationProfile $profile): array
    {
        $fields->only('@context', 'linked_dids');
        if ($fields->string('@context') !== self::CONTEXT) {
            $fields->fail('@context', 'invalid_context', 'Expected the DIF DID Configuration v1 context.');
        }

        $origin = self::check($fields);
        if ($origin->scheme !== 'https') {
            if ($profile === ValidationProfile::Strict) {
                $fields->fail('linked_dids', 'invalid_origin', 'Domain linkage requires HTTPS.');
            }
            $fields->warn('linked_dids', 'invalid_origin', 'HTTP domain linkage is for local testing only.');
        }

        return ['@context' => self::CONTEXT, 'linked_dids' => $fields->list('linked_dids')];
    }

    public static function bind(Fields $fields, PublicationContext $context): void
    {
        if (self::check($fields)->key() === Origin::fromString($context->origin)->key()) {
            return;
        }

        $fields->fail('linked_dids', 'origin_mismatch', 'Credentials must match the publication origin.');
    }

    public static function expiresAt(Fields $fields): DateTimeImmutable
    {
        $earliest = null;
        foreach (self::entries($fields) as [$vc]) {
            $end = $vc->date('expirationDate');
            if ($earliest !== null && $end >= $earliest) {
                continue;
            }

            $earliest = $end;
        }

        return $earliest ?? throw new LogicException('Expected validated credentials.');
    }

    /** @return Generator<string, array{Fields, ?Fields}> */
    private static function entries(Fields $fields): Generator
    {
        foreach ($fields->list('linked_dids') as $index => $entry) {
            $path = "linked_dids.$index";
            $claims = \is_string($entry) ? self::jwt($fields, $entry, $path) : null;
            $vc = $claims?->object('vc') ?? $fields->record($entry, $path);
            yield $path => [$vc, $claims];
        }
    }

    private static function check(Fields $fields): Origin
    {
        $origin = null;
        foreach (self::entries($fields) as $path => [$vc, $claims]) {
            $current = self::credential($vc, $claims);
            if ($origin !== null && $current->key() !== $origin->key()) {
                $fields->fail($path, 'origin_mismatch', 'All credentials must share one origin.');
            }
            $origin = $current;
        }

        return $origin ?? throw new LogicException('Expected a non-empty credential list.');
    }

    private static function credential(Fields $vc, ?Fields $claims): Origin
    {
        $vc->only('@context', 'type', 'issuer', 'issuanceDate', 'expirationDate', 'credentialSubject', 'proof');
        self::credentialTerms($vc);

        $subject = $vc->object('credentialSubject');
        $subject->only('id', 'origin');
        $did = $subject->string('id', self::DID);
        $origin = Origin::tryFromString($subject->string('origin'));
        if ($origin === null || $vc->string('issuer') !== $did) {
            $vc->fail('credentialSubject', 'invalid_subject', 'Expected an origin and a subject DID equal to the issuer.');
        }

        $start = $vc->date('issuanceDate');
        $end = $vc->date('expirationDate');
        if ($start >= $end) {
            $vc->fail('expirationDate', 'invalid_validity', 'Expected expiration after issuance.');
        }
        if ($claims === null) {
            self::proof($vc->object('proof'));
        } elseif ($vc->has('proof') || $claims->string('iss') !== $did || $claims->string('sub') !== $did
            || ($claims->has('nbf') && $claims->int('nbf') !== $start->getTimestamp())
            || ($claims->has('exp') && $claims->int('exp') !== $end->getTimestamp())) {
            $claims->fail('vc', 'invalid_claims', 'Expected matching JWT claims and a credential without proof.');
        }

        return $origin;
    }

    private static function current(Fields $vc, DateTimeImmutable $now): void
    {
        if ($now >= $vc->date('expirationDate')) {
            $vc->fail('expirationDate', 'expired', 'The credential has expired.');
        }
        if ($now >= $vc->date('issuanceDate')) {
            return;
        }

        $vc->fail('issuanceDate', 'invalid_validity', 'The credential is not valid yet.');
    }

    private static function credentialTerms(Fields $vc): void
    {
        $contexts = $vc->strings('@context');
        if ($contexts[0] !== 'https://www.w3.org/2018/credentials/v1' || !\in_array(self::CONTEXT, $contexts, true)
            || \count(array_unique($contexts)) !== \count($contexts)) {
            $vc->fail('@context', 'invalid_credential', 'Start with the VC v1 context and include the DIF context exactly once.');
        }
        foreach ($contexts as $context) {
            if (EndpointUri::hasAbsoluteUriSyntax($context)) {
                continue;
            }

            $vc->fail('@context', 'invalid_credential', 'Expected absolute context URIs.');
        }

        $types = $vc->strings('type', '/^\S+$/uD');
        if (\in_array('VerifiableCredential', $types, true) && \in_array('DomainLinkageCredential', $types, true)) {
            return;
        }

        $vc->fail('type', 'invalid_credential', 'Include VerifiableCredential and DomainLinkageCredential.');
    }

    private static function proof(Fields $proof): void
    {
        $proof->only('type', 'created', 'verificationMethod', 'proofPurpose', 'proofValue', 'jws');
        $proof->string('type', '/^[A-Za-z][A-Za-z0-9_-]*$/D');
        $proof->date('created');
        $proof->string('verificationMethod', '/^did:[a-z0-9]+:[^#\s]+#[^#\s]+$/D');
        if ($proof->string('proofPurpose') !== 'assertionMethod' || $proof->has('jws') === $proof->has('proofValue')) {
            $proof->fail('proofPurpose', 'invalid_proof', 'Expected an assertion proof with one signature.');
        }
        if ($proof->has('proofValue')) {
            $proof->string('proofValue', '/^[a-zA-Z0-9_-]+$/D');
            return;
        }

        $jws = $proof->string('jws', '/^[\w-]+\.\.[\w-]+$/D');
        [$protected, , $signature] = explode('.', $jws);
        $header = self::part($proof, $protected, 'jws');
        $header->only('alg', 'b64', 'crit', 'kid');
        self::algorithm($header);
        if ($header->has('kid')) {
            $header->string('kid', '/^\S+$/D');
        }
        if ($header->bool('b64') || $header->strings('crit') !== ['b64']) {
            $proof->fail('jws', 'invalid_jws', 'Expected a detached unencoded assertion signature.');
        }
        self::decode($proof, $signature);
    }

    private static function jwt(Fields $fields, #[SensitiveParameter] string $token, string $path): Fields
    {
        if (\strlen($token) > 262144 || substr_count($token, '.') !== 2) {
            $fields->fail($path, 'invalid_jwt', 'Expected a compact signed JWT.');
        }
        [$protected, $payload, $signature] = explode('.', $token);
        $header = self::part($fields, $protected, $path);
        $header->only('kid', 'alg');
        $header->string('kid', '/^\S+$/D');
        self::algorithm($header);
        self::decode($fields, $signature);
        $claims = self::part($fields, $payload, $path);
        $claims->only('iss', 'sub', 'vc', 'exp', 'nbf');

        return $claims;
    }

    private static function algorithm(Fields $header): void
    {
        $header->string('alg', '/^(?:EdDSA|Ed25519|Ed448|ES256K|(?:ES|RS|PS)(?:256|384|512))$/D');
    }

    private static function part(Fields $fields, #[SensitiveParameter] string $part, string $path): Fields
    {
        $json = self::decode($fields, $part);
        if ((new JsonParser())->parse($json, new ParseContext())->value() === null || stripos($json, 'PRIVATE KEY') !== false) {
            $fields->fail($path, 'invalid_jwt', 'Expected unambiguous public JSON claims.');
        }

        return $fields->record(json_decode($json, true), $path);
    }

    private static function decode(Fields $fields, #[SensitiveParameter] string $part): string
    {
        $bytes = base64_decode(strtr($part, '-_', '+/'), true);
        if ($bytes === false || $bytes === '' || rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=') !== $part) {
            $fields->fail('', 'invalid_encoding', 'Expected an unpadded base64url value.');
        }

        return $bytes;
    }
}
