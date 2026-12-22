<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Capability;

use Alianet\WellKnown\Document\Definitions;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Http\AcmeChallenge;
use Alianet\WellKnown\Http\AppSpecific;
use Alianet\WellKnown\Http\Ashrae;
use Alianet\WellKnown\Http\Brski;
use Alianet\WellKnown\Http\Cmp;
use Alianet\WellKnown\Http\Coap;
use Alianet\WellKnown\Http\CoapEap;
use Alianet\WellKnown\Http\CyclicTrigger;
use Alianet\WellKnown\Http\Dots;
use Alianet\WellKnown\Http\Edhoc;
use Alianet\WellKnown\Http\Est;
use Alianet\WellKnown\Http\Genid;
use Alianet\WellKnown\Http\Hoba;
use Alianet\WellKnown\Http\IdpProxy;
use Alianet\WellKnown\Http\LookingGlass;
use Alianet\WellKnown\Http\Masque;
use Alianet\WellKnown\Http\Mercure;
use Alianet\WellKnown\Http\Ni;
use Alianet\WellKnown\Http\OhttpGateway;
use Alianet\WellKnown\Http\PkiValidation;
use Alianet\WellKnown\Http\Rd;
use Alianet\WellKnown\Http\Route;
use Alianet\WellKnown\Http\StunKey;
use Alianet\WellKnown\Http\Thread;

final class ResourceCatalog
{
    // Classification, IANA suffix, specification version and URL, and authoring scope by concrete ID.
    private const array NON_DOCUMENTS = [
        AcmeChallenge::ID => [
            'registered', AcmeChallenge::ID,
            'RFC 8555 §§8.1, 8.3',
            'https://www.rfc-editor.org/rfc/rfc8555.html#section-8.3',
            'basic',
        ],
        AppSpecific::ID => [
            'registered', AppSpecific::ID,
            'Application-specific purposes, 2021-05-25, Usage 1–5',
            AppSpecific::REFERENCE,
            'basic',
        ],
        Brski::ID => ['registered', Brski::ID, 'RFC 8995 §5 and BRSKI-PRM draft 23 §7', Brski::REFERENCE, 'basic'],
        Cmp::ID => ['registered', Cmp::ID, 'RFC 9811 §3', Cmp::REFERENCE, 'basic'],
        Est::ID => ['registered', Est::ID, 'RFC 7030 §§3–4, RFC 8951 and RFC 9908', Est::REFERENCE, 'basic'],
        PkiValidation::ID => ['registered', PkiValidation::ID, 'CA/B Forum TLS BR 2.3.2 §3.2.2.4.18', PkiValidation::REFERENCE, 'basic'],
        Genid::ID => ['registered', Genid::ID, 'RDF 1.1 Concepts §3.5', Genid::REFERENCE, 'basic'],
        Ni::ID => ['registered', Ni::ID, 'RFC 6920 §§3–4', Ni::REFERENCE, 'basic'],
        OhttpGateway::ID => ['registered', OhttpGateway::ID, 'RFC 9540 §§5–6, RFC 9458', OhttpGateway::REFERENCE, 'basic'],
        StunKey::ID => ['registered', StunKey::ID, 'RFC 7635 §4.1.1', StunKey::REFERENCE, 'basic'],
        IdpProxy::ID => ['registered', IdpProxy::ID, 'RFC 8827 §7.5', IdpProxy::REFERENCE, 'basic'],
        LookingGlass::ID => ['registered', LookingGlass::ID, 'RFC 8522 §2', LookingGlass::REFERENCE, 'basic'],
        Hoba::ID => ['registered', Hoba::ID, 'RFC 7486 §6', Hoba::REFERENCE, 'basic'],
        CyclicTrigger::ID => ['registered-subpath', CyclicTrigger::ID, 'SmartStandards 2026-06-23', CyclicTrigger::REFERENCE, 'basic'],
        Coap::ID => ['registered', Coap::ID, 'RFC 8323 §§4, 8.3–8.4', Coap::REFERENCE, 'none'],
        CoapEap::ID => ['registered', CoapEap::ID, 'RFC 9820 §§3.2, 4, 9.3–9.6', CoapEap::REFERENCE, 'none'],
        Mercure::ID => ['registered', Mercure::ID, 'Mercure draft-08 §§3, 5, 9.1', Mercure::REFERENCE, 'none'],
        Masque::ID => ['registered', Masque::ID, 'RFC 9298, RFC 9484 and RFC 9931', Masque::REFERENCE, 'none'],
        Dots::ID => ['registered', Dots::ID, 'RFC 9132 §§4.2, 4.4–4.7, 10.2–10.4', Dots::REFERENCE, 'none'],
        Edhoc::ID => ['registered', Edhoc::ID, 'RFC 9528 §§3.9, 10.7–10.10, A.2', Edhoc::REFERENCE, 'none'],
        Rd::ID => ['registered', Rd::ID, 'RFC 9176 §§4, 5, 5.1, 9.6', Rd::REFERENCE, 'none'],
        Thread::ID => ['registered', Thread::ID, 'Thread Group 1.4.1 (registration only)', Thread::REFERENCE, 'none'],
        Ashrae::ID => [
            'registered', Ashrae::ID,
            'ANSI/ASHRAE 135-2012 Addendum am (2016), W.2',
            Ashrae::REFERENCE,
            'none',
        ],
        'apple-developer-domain-association.txt' => [
            'historical-vendor', null,
            'Apple Sign in with Apple account help, living',
            'https://developer.apple.com/help/account/capabilities/configure-sign-in-with-apple-for-the-web',
            'none',
        ],
        'caldav' => [
            'registered', 'caldav',
            'RFC 6764 §§3, 5–7',
            'https://www.rfc-editor.org/rfc/rfc6764.html',
            'basic',
        ],
        'carddav' => [
            'registered', 'carddav',
            'RFC 6764 §§4–7',
            'https://www.rfc-editor.org/rfc/rfc6764.html',
            'basic',
        ],
        'change-password' => [
            'registered', 'change-password',
            'W3C WD 2024-06-03 §2',
            'https://www.w3.org/TR/2024/WD-change-password-url/#semantics',
            'basic',
        ],
        'webfinger' => [
            'registered', 'webfinger',
            'RFC 7033 §§4–5, 9',
            'https://www.rfc-editor.org/rfc/rfc7033.html',
            'basic',
        ],
    ];

    public static function get(string $id): ?ResourceCapability
    {
        $standard = Standard::tryFrom($id);
        if ($standard !== null) {
            return self::document($standard);
        }

        $metadata = self::NON_DOCUMENTS[$id] ?? null;
        if ($metadata === null) {
            return null;
        }

        [$classification, $registration, $version, $reference, $authoring] = $metadata;
        $route = Route::tryFrom($id);
        $kind = self::nonDocumentKind($id, $route);

        return new ResourceCapability(
            $id,
            $classification,
            $registration,
            $version,
            $reference,
            \in_array($kind, [HandlingKind::Route, HandlingKind::Service], true) ? 'L3' : 'L0',
            $authoring,
            null,
            $route,
            $kind,
        );
    }

    /** @return list<ResourceCapability> Ordered by concrete ID. */
    public static function all(): array
    {
        $ids = [...array_keys(self::NON_DOCUMENTS), ...array_column(Standard::cases(), 'value')];
        sort($ids, \SORT_STRING);

        return array_values(array_filter(array_map(self::get(...), $ids)));
    }

    /** @return list<ResourceCapability> Concrete paths for an exact IANA suffix. */
    public static function forRegistration(string $suffix): array
    {
        return array_values(array_filter(
            self::all(),
            static fn(ResourceCapability $resource): bool => $resource->registrationSuffix === $suffix,
        ));
    }

    /** @return list<Standard> In legacy configuration template order. */
    public static function staticDocuments(): array
    {
        return Standard::cases();
    }

    private static function nonDocumentKind(string $id, ?Route $route): ?HandlingKind
    {
        return match ($id) {
            Ashrae::ID, Coap::ID, CoapEap::ID, Dots::ID, Edhoc::ID, Masque::ID, Mercure::ID, Rd::ID, Thread::ID => HandlingKind::ExternalService,
            AcmeChallenge::ID, AppSpecific::ID, Brski::ID, Cmp::ID, CyclicTrigger::ID, Est::ID, Genid::ID, Hoba::ID, IdpProxy::ID, LookingGlass::ID, Ni::ID, OhttpGateway::ID, PkiValidation::ID, StunKey::ID => HandlingKind::Service,
            default => $route === null ? null : HandlingKind::Route,
        };
    }

    private static function document(Standard $standard): ResourceCapability
    {
        $id = $standard->value;
        $definition = Definitions::get($standard);
        $metadata = $definition->metadata;

        return new ResourceCapability(
            $id,
            $metadata->classification,
            $metadata->classification === 'registered' ? $id : $metadata->parentSuffix,
            $metadata->version,
            $metadata->reference ?? $definition->reference,
            $definition->proof ? 'L1' : 'L2',
            $metadata->authoring,
            $standard,
            Route::tryFrom($id),
            $definition->proof ? HandlingKind::Proof : HandlingKind::Document,
        );
    }
}
