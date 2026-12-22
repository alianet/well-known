<?php

declare(strict_types=1);

namespace Alianet\WellKnown\Tests;

use Alianet\WellKnown\Capability\ConsumerLevel;
use Alianet\WellKnown\Capability\PathStrategy;
use Alianet\WellKnown\Capability\PublicationMode;
use Alianet\WellKnown\Capability\ResourceCatalog;
use Alianet\WellKnown\Document\Configuration;
use Alianet\WellKnown\Document\Severity;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Origin;
use Alianet\WellKnown\Http\Route;
use Alianet\WellKnown\Registry\Registry;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ResourceCatalogTest extends TestCase
{
    private const string HISTORICAL = 'apple-developer-domain-association.txt';

    public function testCatalogCoversEveryConcreteEndpointInStableOrder(): void
    {
        $all = ResourceCatalog::all();
        $expected = array_unique([
            ...array_column(Standard::cases(), 'value'),
            ...array_column(Route::cases(), 'value'),
            'acme-challenge',
            'appspecific',
            'ashrae',
            'brski',
            'cmp',
            'coap',
            'coap-eap',
            'cyclic-trigger',
            'dots',
            'edhoc',
            'rd',
            'thread',
            'est',
            'genid',
            'pki-validation',
            'hoba',
            'idp-proxy',
            'looking-glass',
            'masque',
            'mercure',
            'ni',
            'ohttp-gateway',
            'stun-key',
            self::HISTORICAL,
        ]);
        sort($expected, \SORT_STRING);
        self::assertCount(66, $all);
        self::assertSame($expected, array_column($all, 'id'));
        self::assertSame(Standard::cases(), ResourceCatalog::staticDocuments());

        $registry = Registry::default();
        foreach ($all as $capability) {
            $id = $capability->id;
            $standard = Standard::tryFrom($id);
            $route = Route::tryFrom($id);
            self::assertSame($standard, $capability->standard);
            self::assertSame($route, $capability->httpRoute);
            if (\in_array($id, ['ashrae', 'coap', 'coap-eap', 'edhoc', 'mercure', 'rd', 'thread'], true)) {
                self::assertSame([], $capability->httpMethods());
                self::assertSame([], $capability->publicationModes());
                self::assertSame(PathStrategy::Fixed, $capability->pathStrategy);
                self::assertSame('/.well-known/' . $id, $capability->basePath);
                self::assertSame(['ashrae' => 'text/plain', 'coap-eap' => 'application/coap-eap', 'edhoc' => 'application/edhoc+cbor-seq', 'mercure' => 'text/event-stream'][$id] ?? null, $capability->mediaType);
                continue;
            }
            if ($id === 'masque') {
                self::assertSame([], $capability->httpMethods());
                self::assertSame([], $capability->publicationModes());
                self::assertSame(PathStrategy::Template, $capability->pathStrategy);
                self::assertSame('/.well-known/masque', $capability->basePath);
                self::assertNull($capability->mediaType);
                continue;
            }
            if ($id === 'dots') {
                self::assertSame([], $capability->httpMethods());
                self::assertSame([], $capability->publicationModes());
                self::assertSame(PathStrategy::Template, $capability->pathStrategy);
                self::assertSame('/.well-known/dots/{operation}', $capability->basePath);
                self::assertSame('application/dots+cbor', $capability->mediaType);
                continue;
            }
            if ($id === 'cyclic-trigger') {
                self::assertSame(['POST'], $capability->httpMethods());
                self::assertSame('/.well-known/cyclic-trigger/go', $capability->basePath);
                self::assertSame('application/json', $capability->mediaType);
                self::assertSame([PublicationMode::Dynamic], $capability->publicationModes());
                continue;
            }
            if ($id === 'idp-proxy') {
                self::assertSame(['GET', 'HEAD'], $capability->httpMethods());
                self::assertSame('/.well-known/idp-proxy/{protocol}', $capability->basePath);
                self::assertSame('text/javascript', $capability->mediaType);
                self::assertSame([PublicationMode::Dynamic, PublicationMode::Redirect], $capability->publicationModes());
                continue;
            }
            if ($id === 'looking-glass') {
                self::assertSame(['GET', 'HEAD'], $capability->httpMethods());
                self::assertSame('/.well-known/looking-glass/v1/{command}', $capability->basePath);
                self::assertSame('application/json', $capability->mediaType);
                self::assertSame([PublicationMode::Dynamic, PublicationMode::Redirect], $capability->publicationModes());
                continue;
            }
            if ($id === 'hoba') {
                self::assertSame(['POST'], $capability->httpMethods());
                self::assertSame('/.well-known/hoba/{operation}', $capability->basePath);
                self::assertSame([PublicationMode::Dynamic, PublicationMode::Redirect], $capability->publicationModes());
                continue;
            }
            if ($id === 'cmp') {
                self::assertSame(['POST'], $capability->httpMethods());
                self::assertSame('/.well-known/cmp', $capability->basePath);
                self::assertSame('application/pkixcmp', $capability->mediaType);
                self::assertSame([PublicationMode::Dynamic, PublicationMode::Redirect], $capability->publicationModes());
                continue;
            }
            if ($id === 'brski' || $id === 'est') {
                self::assertSame(['POST', 'GET', 'HEAD'], $capability->httpMethods());
                self::assertSame('/.well-known/' . $id . '/{operation}', $capability->basePath);
                self::assertNull($capability->mediaType);
                self::assertSame([PublicationMode::Dynamic, PublicationMode::Redirect], $capability->publicationModes());
                continue;
            }
            if ($id === 'stun-key') {
                self::assertSame(['GET', 'HEAD'], $capability->httpMethods());
                self::assertSame('/.well-known/stun-key', $capability->basePath);
                self::assertSame('application/json', $capability->mediaType);
                self::assertSame([PublicationMode::Dynamic], $capability->publicationModes());
                continue;
            }
            if ($id === 'ohttp-gateway') {
                self::assertSame(['GET', 'HEAD', 'POST'], $capability->httpMethods());
                self::assertSame('/.well-known/ohttp-gateway', $capability->basePath);
                self::assertNull($capability->mediaType);
                self::assertSame([PublicationMode::Dynamic, PublicationMode::Redirect], $capability->publicationModes());
                continue;
            }
            if ($id === 'ni') {
                self::assertSame(['GET', 'HEAD'], $capability->httpMethods());
                self::assertSame('/.well-known/ni/{algorithm}/{digest}', $capability->basePath);
                self::assertNull($capability->mediaType);
                self::assertSame([PublicationMode::Dynamic, PublicationMode::Redirect], $capability->publicationModes());
                continue;
            }
            if ($id === 'appspecific' || $id === 'genid') {
                self::assertSame(['GET', 'HEAD'], $capability->httpMethods());
                self::assertSame($id === 'genid' ? '/.well-known/genid/{id}' : '/.well-known/appspecific/{name}', $capability->basePath);
                self::assertNull($capability->mediaType);
                self::assertSame([PublicationMode::Dynamic, PublicationMode::Redirect], $capability->publicationModes());
                continue;
            }
            if ($id === 'pki-validation') {
                self::assertSame(['GET', 'HEAD'], $capability->httpMethods());
                self::assertSame('/.well-known/pki-validation/{filename}', $capability->basePath);
                self::assertSame('text/plain', $capability->mediaType);
                self::assertSame([PublicationMode::Dynamic, PublicationMode::Redirect], $capability->publicationModes());
                continue;
            }
            if ($id === 'acme-challenge') {
                self::assertSame(['GET', 'HEAD'], $capability->httpMethods());
                self::assertSame('/.well-known/acme-challenge/{token}', $capability->basePath);
                self::assertSame('application/octet-stream', $capability->mediaType);
                self::assertSame([PublicationMode::Dynamic, PublicationMode::Redirect], $capability->publicationModes());
                continue;
            }
            self::assertSame($route?->methods() ?? [], $capability->httpMethods());
            self::assertSame(ConsumerLevel::Catalog, $capability->consumerLevel);
            self::assertSame($standard?->path() ?? '/.well-known/' . $id, $capability->basePath);
            self::assertSame($standard?->mediaType() ?? ($route === Route::WebFinger ? 'application/jrd+json' : null), $capability->mediaType);
            $modes = $standard === null ? [] : [PublicationMode::Static];
            if ($route !== null) {
                $modes[] = $route->isRedirect() ? PublicationMode::Redirect : PublicationMode::Dynamic;
            }

            self::assertSame($modes, $capability->publicationModes());
            if ($capability->registrationSuffix !== null) {
                self::assertNotNull($registry->get($capability->registrationSuffix)?->status);
            } else {
                self::assertNull($registry->get($id)?->status);
            }
        }
    }

    public function testNamespaceLookupIsExactAndHistoricalEntryCannotPublish(): void
    {
        $registry = Registry::default();
        self::assertNotNull($registry->get('matrix')?->status);
        self::assertNull(ResourceCatalog::get('matrix'));
        self::assertNull(ResourceCatalog::get('tpcd'));
        self::assertSame(['tpcd/grace-period.json'], array_column(ResourceCatalog::forRegistration('tpcd'), 'id'));
        foreach (['matrix/client', 'matrix/server'] as $id) {
            self::assertNull($registry->get($id));
            self::assertSame('matrix', ResourceCatalog::get($id)?->registrationSuffix);
        }

        self::assertNull($registry->get('jwks.json'));
        self::assertSame('implementation-convention', ResourceCatalog::get('jwks.json')?->classification);
        foreach (['apple-developer-merchantid-domain-association', 'apple-developer-merchantid-domain-association.txt'] as $id) {
            $proof = ResourceCatalog::get($id);
            self::assertNotNull($proof);
            self::assertSame('L1', $proof->implementationLevel);
            self::assertSame('raw', $proof->authoringCoverage);
            self::assertNull($proof->registrationSuffix);
        }

        self::assertNotNull($registry->get(self::HISTORICAL));
        $historical = ResourceCatalog::get(self::HISTORICAL);
        self::assertNotNull($historical);
        self::assertSame('L0', $historical->implementationLevel);
        self::assertSame([], $historical->publicationModes());
        self::assertNull(ResourceCatalog::get('Security.txt'));
        self::assertNull(ResourceCatalog::get('/.well-known/security.txt'));
        self::assertNull(ResourceCatalog::get('missing'));
        self::assertSame([], Configuration::fromArray(['endpoints' => ['security.txt' => []]])->documents);

        $this->expectException(InvalidArgumentException::class);
        Configuration::fromArray(['endpoints' => [self::HISTORICAL => ['enabled' => true]]]);
    }

    public function testDescriptorLinksToPathAndOriginPolicies(): void
    {
        self::assertSame(PathStrategy::Fixed, ResourceCatalog::get('matrix/client')?->pathStrategy);
        self::assertSame(PathStrategy::WellKnownBeforeIdentifierPath, ResourceCatalog::get('oauth-authorization-server')?->pathStrategy);
        self::assertSame(PathStrategy::WellKnownBeforeIdentifierPath, ResourceCatalog::get('oauth-protected-resource')?->pathStrategy);
        self::assertSame(PathStrategy::WellKnownAfterIdentifierPath, ResourceCatalog::get('openid-configuration')?->pathStrategy);

        $origin = Origin::fromString('http://localhost:8080');
        $security = ResourceCatalog::get('security.txt');
        self::assertNotNull($security);
        self::assertSame(Severity::Error, $security->publicationOriginIssue($origin)?->severity);
        self::assertSame(Severity::Warning, $security->publicationOriginIssue($origin, ValidationProfile::Development)?->severity);
        self::assertSame(Severity::Warning, $security->publicationOriginIssue($origin, ValidationProfile::Testing)?->severity);
    }
}
