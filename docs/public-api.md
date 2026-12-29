# Public API for Core 0.2.0

The namespace is `Alianet\WellKnown`. PHP ^8.3 and the date, filter, hash,
json, pcre and random platform extensions are required. No third-party runtime
library, framework or network service is required.
PHPDoc on source declarations
specifies collection shapes; native `array` alone is not the whole input contract.

## Supported integration points

| Namespace | Supported role |
| --- | --- |
| `Registry` | `Registry::default`, `fromIanaCsv`, `fromSnapshots`, `removedOn`, `get`, `all`, `byCategory`, `search`; immutable `Entry`, `Category`, `Status`. Lookups use exact registry suffixes, not concrete resource IDs. Caller owns supplied CSV streams; the bundled snapshot is offline. |
| `Capability` | `RegistryCoverage::forRegistry` reports current suffix coverage. `ResourceCatalog::get/all/forRegistration` and its descriptor/enums describe concrete publication resources, modes, paths and C0 consumer scope. Registry presence does not imply implementation. |
| `Configuration` | `AuthoringSchema::load`, field/catalog inspection, static and mixed schema export, `RedirectRoute::assess`, `InvalidRouteConfiguration`. Metadata does not replace contextual validation. |
| `Document` | `Configuration::fromArray` with separate `documents` and `routes` maps, `Document`, `Standard`, `EndpointDefinition`, `DocumentProvider`, `Validator`, `Renderer`, `RenderedDocument`, `ValidationIssue`, `ValidationResult`, `Severity`, `ValidationProfile`, `InvalidDocument`. Authoring, validation and rendering are offline. |
| `Publication` | `PublicationAssessor::document/route`, `PublicationAssessment`, `AssessmentStatus`, `UnsupportedPublication`. Separate document validity, origin policy, mode eligibility and strict local checks; deployment readiness remains not evaluated. |
| `Http` | `Origin`, `Endpoint` factories, `Route`, `EndpointContext`, `EndpointResolver::resolve`, `EndpointResult`, `ResponsePolicy`, `WebFingerProvider`, `WebFingerRecord`, `AcmeChallengeStore`, `AcmeChallenge`, `AppSpecific`, `AppSpecificFile`, `AppSpecificStore`, `Ashrae`, `Brski`, `BrskiHandler`, `Cmp`, `CmpHandler`, `Coap`, `CoapEap`, `CyclicTrigger`, `CyclicTriggerHandler`, `Dots`, `Edhoc`, `Est`, `EstHandler`, `Genid`, `GenidHandler`, `GenidDescription`, `Hoba`, `HobaHandler`, `IdpProxy`, `IdpProxyHandler`, `LookingGlass`, `LookingGlassHandler`, `Masque`, `Mercure`, `Ni`, `NiHandler`, `NiObject`, `OhttpGateway`, `OhttpGatewayHandler`, `PkiValidation`, `PkiValidationHandler`, `PkiProof`, `Rd`, `StunKey`, `StunKeyHandler`, `Thread`, `ServiceProvider`, `ServiceDefinition`, `ServiceResolver`, `ServicePath`, `PathParameter`. Adapters select a trusted origin, preserve raw path/query bytes and emit the returned result. |
| `StaticPublishing` | `PublicationPlan::fromConfiguration/path`, `FilesystemGenerator` constructor and diff/dryRun/check/generate/clean, `Change`, `ChangeKind`, `PublicationFailed`. Files and response policies share relative path keys. Hosting must apply the supplied response policy. |

Types marked `@internal` in source are implementation details even when PHP
visibility is public. This includes document encoding/field/policy helpers,
`Http\EndpointUri`, `Http\WebFingerQuery`, `Registry\IanaCsv`, and filesystem
helpers. Method-level `@internal` also applies to the `ResourceCapability` constructor
and `Standard::contextualPath`. `Endpoint::pathFor/respond` and
`ResponsePolicy::forRoute` are Core collaboration methods, not adapter
extension points. Consult source annotations for the exact method set.
Private constructors require factories; public DTO constructors remain
available but do not imply that arbitrary values satisfy publication invariants.

The 0.2.0 coverage API adds `ResourceCapability::$handlingKind` and
`isWithdrawn(Registry)`. Existing descriptor properties and enum values remain
available. Code serializing all public properties will see an extra nullable
backed enum. See [coverage and retained registrations](capabilities.md#iana-coverage).

## Extension and ownership contracts

Implement `WebFingerProvider::find(string $resource): ?WebFingerRecord` for public,
tenant-scoped lookups. The provider owns lookup authorization, availability and
record data. Core does not dereference resource URIs. Custom registry entries can
be supplied through the registry factories; they cannot claim IANA registration
status. This does not register a new built-in document renderer or HTTP route.

The four document interfaces permit composition around the concrete immutable
`Document` and `RenderedDocument` types. Their minimal signatures have no profile
or clock arguments. `Standard` provides optional clock/profile arguments; callers
needing those options should use that concrete entry point. There is no generic
handler/plugin registration API.

Core owns field and contextual rules, exact protocol identifier preservation,
origin equivalence, rendering and response policy. CLI owns input loading and user
interaction; Bundle owns DI, trusted request mapping and response adaptation.
Neither adapter should duplicate the rules. Generic origin syntax accepts HTTP,
localhost, IPv4, IPv6, service names and ports; the selected resource/profile owns
transport restrictions. Development acceptance is not strict compliance.

`Standard::validate/render` check fields, not complete deployment readiness.
Use the assessor with an explicit origin and mode before publication. A valid
OAuth document can still be unsupported by the static planner. Compare origin
identity with `Origin::key()`; retain configured identifier bytes for protocols.

Validation issues expose stable code, severity, field path and reference.
Human messages are explanatory, not machine identifiers. `InvalidDocument` and
`UnsupportedPublication` carry typed issues. Configuration and argument failures
can also throw PHP `InvalidArgumentException`/`ValueError`; filesystem publication
uses `PublicationFailed`. Do not parse exception messages or expose configuration
values and exception traces to untrusted clients. A resolver miss is `null`, while
a matched route can return an HTTP 404 result.

## Minimal integration example

```php
use Alianet\WellKnown\Document\Configuration;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Http\Endpoint;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResolver;
use Alianet\WellKnown\Publication\PublicationAssessor;
use Alianet\WellKnown\StaticPublishing\PublicationPlan;

// Empty configuration enables nothing and writes nothing.
$empty = PublicationPlan::fromConfiguration(Configuration::fromArray([]), 'https://example.com');
$document = Standard::Gpc->provide(['gpc' => true, 'lastUpdate' => '2026-12-03']);
$assessment = PublicationAssessor::document($document, 'https://example.com');
$resolver = new EndpointResolver([
    'https://example.com' => [Endpoint::discovery($document, 'https://example.com')],
]);
$result = $resolver->resolve(new EndpointContext('https://example.com', 'GET', '/.well-known/gpc.json'));
```

See [documents](documents.md), [HTTP](http.md), [static publication](static-publishing.md),
[assessment](publication-assessment.md), [capabilities](capabilities.md),
[authoring schema](authoring-schema.md) and [profiles](validation-profiles.md)
for complete inputs, operational boundaries and examples.

## Unreleased Wire API

The [Wire API](wire.md) adds `WireParser`, `JsonParser`, `JsonDocumentParser`,
`TextParser`, `ParseContext`, `ParseLimits`, `ParseResult`, `ParseOutcome`,
`ParseCode`, `Diagnostic`, `IdentityMatch`, `OpaqueFile`, the
`Wire\Model` value types, `ResponseHeaderPolicy`, `HeaderRule`,
`HeaderRequirement` and `HeaderValueComparison`. `JwkSetAssessment` and
`GpcAssessment` are separate assessed views, not replacements for the raw tree.
Internal readers, profile families, base58/DER helpers and their budgets are
implementation details, not extension points.

Existing positional and named arguments retain their order and names.
`ParseContext::$evaluatedAt` and `$specificationRevision` now accept null and
default to null; metadata does not select a specification or assess freshness.
`profileVersion` defaults to 1. Custom parsers should follow the documented
byte-limit/version/representation precedence. `HeaderRule` appends `comparison`
with a `SingleAsciiInsensitive` default; compare parsed tokens with
`matchesValues()` and assess field presence separately.

`ParseResult` appends optional `jwkSet` and `gpc` arguments. Consumers must use
`jwkSet()->keys()` for assessed JWKS candidates, handle an empty candidate list,
and use nullable `gpc()` members for known support/date values. Raw nodes can
contain skipped keys and invalid GPC members. Neither view establishes trust.
Use `safeDiagnostics()` for logging; the debug view now contains that summary.
Whole-object export remains unsafe. New `ParseCode` cases are additive but
affect exhaustive enum matches; human messages are not stable identifiers.

The [scope matrix](release-scope-unreleased.md) distinguishes these additions
from released publication support. No consumer level is raised by this API.

## Pre-1.0 change policy

Core remains pre-1.0. Within 0.2.x preserve supported signatures, constructor parameter names (including named
arguments), DTO properties, enum values, collection shapes and diagnostic codes
where possible. Additive behavior still requires regression and impact review.
Necessary security or confirmed compliance corrections may tighten acceptance;
document affected inputs and migration in release notes. Breaking supported API
changes belong in a new minor release with explicit migration notes and adapter
impact review. Internal helpers can change without that compatibility commitment.

Do not remove or hide an API used by CLI/Bundle without a migration plan. Adapter
constraint changes require compatibility testing against released Core versions.
Capability additions do not imply
new protocol guarantees; regenerate and review metadata and examples together.
