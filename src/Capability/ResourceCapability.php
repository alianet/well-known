<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Capability;

use Alianet\WellKnown\Document\PublicationPolicy;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationIssue;
use Alianet\WellKnown\Document\ValidationProfile;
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
use Alianet\WellKnown\Http\Origin;
use Alianet\WellKnown\Http\PkiValidation;
use Alianet\WellKnown\Http\Rd;
use Alianet\WellKnown\Http\Route;
use Alianet\WellKnown\Http\StunKey;
use Alianet\WellKnown\Http\Thread;
use Alianet\WellKnown\Registry\Registry;
use Alianet\WellKnown\Registry\Status;
use LogicException;

final readonly class ResourceCapability
{
    private const array ORIGIN_POLICIES = [
        AppSpecific::ID => AppSpecific::class,
        Ashrae::ID => Ashrae::class,
        Masque::ID => Masque::class,
        Mercure::ID => Mercure::class,
        Brski::ID => Brski::class,
        PkiValidation::ID => PkiValidation::class,
        Est::ID => Est::class,
        Hoba::ID => Hoba::class,
        IdpProxy::ID => IdpProxy::class,
        LookingGlass::ID => LookingGlass::class,
        OhttpGateway::ID => OhttpGateway::class,
        StunKey::ID => StunKey::class,
    ];

    private const array LOOKUP_METHODS = [
        AcmeChallenge::ID => AcmeChallenge::METHODS,
        AppSpecific::ID => AppSpecific::METHODS,
        PkiValidation::ID => PkiValidation::METHODS,
        Genid::ID => Genid::METHODS,
        Ni::ID => Ni::METHODS,
        OhttpGateway::ID => OhttpGateway::METHODS,
        StunKey::ID => StunKey::METHODS,
        IdpProxy::ID => IdpProxy::METHODS,
        LookingGlass::ID => LookingGlass::METHODS,
    ];

    public string $basePath;
    public PathStrategy $pathStrategy;
    public ?string $mediaType;
    public ConsumerLevel $consumerLevel;

    /**
     * @internal Use ResourceCatalog to look up descriptors.
     * @param 'L0'|'L1'|'L2'|'L3' $implementationLevel
     * @param 'none'|'raw'|'basic'|'extended'|'complete-scoped' $authoringCoverage
     * @param Route|null $httpRoute Key for the method and response policies in Route and ResponsePolicy.
     * @param 'registered'|'registered-subpath'|'vendor'|'historical-vendor'|'implementation-convention' $classification
     */
    public function __construct(
        public string $id,
        public string $classification,
        public ?string $registrationSuffix,
        public string $specificationVersion,
        public string $specificationReference,
        public string $implementationLevel,
        public string $authoringCoverage,
        public ?Standard $standard,
        public ?Route $httpRoute,
        public ?HandlingKind $handlingKind = null,
    ) {
        $this->consumerLevel = ConsumerLevel::Catalog;
        if (\in_array($handlingKind, [HandlingKind::Service, HandlingKind::ExternalService], true)) {
            [$this->basePath, $this->mediaType, $this->pathStrategy] = self::serviceMetadata($id);

            return;
        }
        $this->basePath = $standard?->path() ?? '/.well-known/' . $id;
        $this->pathStrategy = $standard?->pathStrategy() ?? PathStrategy::Fixed;
        $this->mediaType = $httpRoute === Route::WebFinger ? Route::WEBFINGER_MEDIA_TYPE : $standard?->mediaType();
    }

    public function isWithdrawn(Registry $registry): bool
    {
        $suffix = $this->registrationSuffix;

        return $suffix !== null && ($registry->removedOn($suffix) !== null
            || \in_array($registry->get($suffix)?->status, [Status::Deprecated, Status::Obsoleted], true));
    }

    /**
     * @return list<PublicationMode> Managed Core modes. External ownership is an adapter capability.
     * Static generation supports root identifiers for the two OAuth resources and OpenID Discovery.
     */
    public function publicationModes(): array
    {
        if ($this->id === CyclicTrigger::ID || $this->id === StunKey::ID) {
            return [PublicationMode::Dynamic];
        }
        if ($this->handlingKind === HandlingKind::Service) {
            return [PublicationMode::Dynamic, PublicationMode::Redirect];
        }
        $modes = $this->standard === null ? [] : [PublicationMode::Static];
        if ($this->httpRoute !== null) {
            $modes[] = $this->httpRoute->isRedirect() ? PublicationMode::Redirect : PublicationMode::Dynamic;
        }

        return $modes;
    }

    /** @return list<string> Methods for the Core HTTP route. Static snippets implement the supported response policies. */
    public function httpMethods(): array
    {
        return match ($this->id) {
            Brski::ID, Est::ID => ['POST', 'GET', 'HEAD'],
            Cmp::ID, CyclicTrigger::ID, Hoba::ID => ['POST'],
            default => self::LOOKUP_METHODS[$this->id] ?? $this->httpRoute?->methods() ?? [],
        };
    }

    /** Evaluate the origin policy for a managed resource after parsing the origin. */
    public function publicationOriginIssue(
        Origin $origin,
        ValidationProfile $profile = ValidationProfile::Strict,
    ): ?ValidationIssue {
        $service = self::ORIGIN_POLICIES[$this->id] ?? null;
        if ($service !== null) {
            return $service::originIssue($origin, $profile);
        }
        $endpoint = $this->standard ?? $this->httpRoute;

        return $endpoint === null ? null : PublicationPolicy::issue($endpoint, $origin, $profile);
    }

    /** @return array{string, ?string, PathStrategy} */
    private static function serviceMetadata(string $id): array
    {
        return match ($id) {
            Ni::ID => [Ni::path()->template, null, PathStrategy::Template],
            Brski::ID => [Brski::TEMPLATE, null, PathStrategy::Template],
            Cmp::ID => [Cmp::BASE, Cmp::MEDIA_TYPE, PathStrategy::Template],
            Est::ID => [Est::TEMPLATE, null, PathStrategy::Template],
            Hoba::ID => [Hoba::TEMPLATE, null, PathStrategy::Template],
            CyclicTrigger::ID => [CyclicTrigger::path()->template, CyclicTrigger::MEDIA_TYPE, PathStrategy::Fixed],
            default => self::lookupMetadata($id),
        };
    }

    /** @return array{string, ?string, PathStrategy} */
    private static function lookupMetadata(string $id): array
    {
        return match ($id) {
            AppSpecific::ID => [AppSpecific::TEMPLATE, null, PathStrategy::Template],
            IdpProxy::ID => [IdpProxy::TEMPLATE, IdpProxy::MEDIA_TYPE, PathStrategy::Template],
            LookingGlass::ID => [LookingGlass::TEMPLATE, LookingGlass::MEDIA_TYPE, PathStrategy::Template],
            PkiValidation::ID => [PkiValidation::path()->template, PkiValidation::MEDIA_TYPE, PathStrategy::Template],
            Genid::ID => [Genid::path()->template, null, PathStrategy::Template],
            AcmeChallenge::ID => [AcmeChallenge::path()->template, AcmeChallenge::MEDIA_TYPE, PathStrategy::Template],
            default => self::externalMetadata($id),
        };
    }

    /** @return array{string, ?string, PathStrategy} */
    private static function externalMetadata(string $id): array
    {
        return match ($id) {
            Masque::ID => [Masque::BASE, null, PathStrategy::Template],
            Mercure::ID => [Mercure::paths()[0]->template, Mercure::MEDIA_TYPE, PathStrategy::Fixed],
            Dots::ID => [Dots::path()->template, Dots::MEDIA_TYPE, PathStrategy::Template],
            Thread::ID => [Thread::path()->template, null, PathStrategy::Fixed],
            Rd::ID => [Rd::path()->template, null, PathStrategy::Fixed],
            default => self::fixedMetadata($id),
        };
    }

    /** @return array{string, ?string, PathStrategy} */
    private static function fixedMetadata(string $id): array
    {
        return match ($id) {
            Ashrae::ID => [Ashrae::path()->template, 'text/plain', PathStrategy::Fixed],
            Coap::ID => [Coap::path()->template, null, PathStrategy::Fixed],
            CoapEap::ID => [CoapEap::path()->template, CoapEap::MEDIA_TYPE, PathStrategy::Fixed],
            Edhoc::ID => [Edhoc::path()->template, Edhoc::MEDIA_TYPE, PathStrategy::Fixed],
            OhttpGateway::ID => [OhttpGateway::paths()[0]->template, null, PathStrategy::Fixed],
            StunKey::ID => [StunKey::paths()[0]->template, StunKey::MEDIA_TYPE, PathStrategy::Fixed],
            default => throw new LogicException('Missing service metadata.'),
        };
    }
}
