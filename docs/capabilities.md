# Resource capabilities

The unreleased [offline JSON and text parsers](wire.md) include
[25 JSON document profiles](wire.md#json-document-profiles),
[11 text profiles](wire.md#text-files) and explicit opaque retention.
Readers can inspect [response header rules](wire.md#response-headers-for-document-gets)
for all 39 document standards. The [Multikey format matrix](wire.md#multikey-format-scope)
records all 23 supported public codecs, exact fixed material sizes, the bounded
variable RSA DER format, and the explicit Cryptid share profile. These are wire
checks, not cryptographic suitability checks. All resource-specific consumer
levels remain C0; parsing does not qualify network retrieval or a complete
consumer protocol. See the [unreleased scope matrix](release-scope-unreleased.md)
and [API changes](public-api.md#unreleased-wire-api).

Use the concrete catalog to inspect what Core can publish. Looking up metadata leaves publication disabled until an application configures and enables it.

```php
use Alianet\WellKnown\Capability\ResourceCatalog;
use Alianet\WellKnown\Registry\Registry;

$matrixClient = ResourceCatalog::get('matrix/client');
$registration = $matrixClient?->registrationSuffix;
$entry = $registration === null ? null : Registry::default()->get($registration);

$jwks = ResourceCatalog::get('jwks.json');
$modes = $jwks?->publicationModes(); // Static and Dynamic
$methods = $jwks?->httpMethods(); // GET and HEAD
```

Lookups are case-sensitive. `ResourceCatalog::all()` lists descriptors in concrete ID order. `get()` returns null for unknown IDs, including registry-only entries such as `matrix`. For `PathStrategy::Template`, `basePath` contains the service template, as in [ACME HTTP-01](standards/acme-challenge.md). Otherwise `basePath` is the root path. For path-bearing OAuth or OpenID discovery, use the linked `Standard::publicationPath()` with the document, configured origin and validation profile. The capability's managed modes describe the available workflows. Static generation supports root identifiers for these protocols.

For an origin-only policy check, pass a parsed `Origin` to `publicationOriginIssue()`. A null result means the origin policy produced no issue. Check the managed modes first, since the historical L0 record has no publication policy. Use [publication assessment](publication-assessment.md) to check a document or route for a specific mode. See the [validation profiles](validation-profiles.md) and [authority and compatibility decision](adr/0002-resource-capabilities.md).

The standalone CLI offers both namespaces.

```sh
well-known describe matrix --format=json
well-known describe matrix/client --capability --format=json
```

## IANA coverage

```php
use Alianet\WellKnown\Capability\RegistryCoverage;
use Alianet\WellKnown\Capability\ResourceCatalog;
use Alianet\WellKnown\Registry\Registry;

$registry = Registry::default();
$report = RegistryCoverage::forRegistry($registry);
printf("%d of %d\n", $report->handled, $report->total);
foreach ($report->missing as $suffix) {
    echo $suffix, "\n";
}
foreach (ResourceCatalog::forRegistration('matrix') as $resource) {
    echo $resource->basePath, ' ', $resource->handlingKind?->value, "\n";
}
```

A current IANA suffix counts once if at least one concrete resource declares
a handling kind. The two Matrix paths share one registration. Vendor entries,
local conventions and archived removals stay outside the total. The report
measures library support independently of site configuration or compliance.

`HandlingKind` distinguishes a generated document, supplied proof, route,
application service and external service. External BACnet/WS discovery has an L0 descriptor
with a fixed path and an origin policy. Its managed modes and methods are empty. The historical Apple L0 descriptor has a null kind.
`isWithdrawn($registry)` checks deprecated and obsoleted registrations and
retained removals without changing the kind or publication modes.

`Registry::default()` includes the local archive. `removedOn($suffix)` returns
the UTC date when removal was first observed, or null. Archived entries keep
their last known IANA fields. For custom streams use `fromSnapshots($csv, $archive)`
with the same headers as the bundled files. `fromIanaCsv($csv)` only imports
the supplied snapshot and extensions. Callers own both streams.
Every archive row must include an eighth column, `Removed On`, with a valid
`YYYY-MM-DD` date. Invalid dates and incorrect row widths raise
`UnexpectedValueException`.

[Cyclic trigger](standards/cyclic-trigger.md) is a dynamic POST service with a fixed path and application handler.

[CMP](standards/cmp.md) is an L3 POST service. The base path expands to exact paths for HTTP operations and configured profiles.

[BRSKI](standards/brski.md) is an L3 service. Its catalog methods are the
union across operations. Redirect mode covers requestvoucher only.

[CoAP-EAP](standards/coap-eap.md) identifies an external CoAP authenticator. Its media type describes the CoAP payload.

[EDHOC](standards/edhoc.md) identifies an external CoAP key exchange service. It has no HTTP methods.
[CoRE Resource Directory](standards/rd.md) simple registration is an external CoAP operation without an HTTP binding.
[Thread](standards/thread.md) has an external owner. Core does not validate the format.

[DOTS](standards/dots.md) describes the operation prefix of an external CoAP signal channel. It has no HTTP methods.

[CoAP over WebSockets](standards/coap.md) is external-only. Core validates the handshake upstream and owns no HTTP methods.

[EST](standards/est.md) uses exact HTTPS operation paths with optional configured CA labels.

[Genid](standards/genid.md) resolves RDF Skolem IRIs via GET and HEAD. The application selects the RDF media type or a redirect target.
[IdP proxy](standards/idp-proxy.md) serves application JavaScript on configured protocol paths or redirects to HTTPS.
[Mercure](standards/mercure.md) reserves the exact external hub path for subscriptions and publications.

[MASQUE](standards/masque.md) exposes default UDP and IP templates for external ownership. The HTTP engine has no tunnel handler.

[Looking Glass](standards/looking-glass.md) validates v1 requests and application JSend responses.

[HOBA](standards/hoba.md) handles registration, logout and challenge POSTs with a trusted application handler or a same-origin redirect.

[Named information](standards/ni.md) verifies public object bytes against their name or redirects GET and HEAD.
[Oblivious HTTP](standards/ohttp-gateway.md) delegates public key discovery and encapsulated messages to a gateway handler.
[STUN key delivery](standards/stun-key.md) requires an application handler and mutual TLS.

[PKI validation](standards/pki-validation.md) serves origin-bound CA proofs or redirects a single filename.

DID Wire identifier coverage: absolute DID URLs for method IDs and relationship
references; absolute URIs for service IDs. Relative references are unsupported
in every profile. See [versioned scope](wire.md#did-url-identifier-roles).

DID Wire uniqueness coverage: duplicate service IDs, duplicate method IDs within
collections, and conflicting method definitions across supported collections
are rejected; identical definitions and references may be shared between
collections. See [policy](wire.md#did-definition-uniqueness).


The DidWeb Wire document ID uses a DNS-only authority in all profiles, with
valid encoded ports and the publisher's strict production hostname policy.
Development/Testing allow local DNS names; IP authorities remain invalid.
See [authority coverage and limitations](wire.md#didweb-authorities-and-local-profiles).

DID Wire path coverage: nonempty DID Core segments with one-pass structural
inspection, rejecting dot segments, encoded separators and nested escapes in
all profiles. Original valid escapes and ports are preserved. See the
[segment policy and Client follow-up](wire.md#didweb-path-segments).

JWKS Wire consumption preserves the raw JSON tree and exposes a separate
structurally assessed key list; unsupported or incomplete keys are excluded
with warnings. Secret recognition still invalidates the whole document.
See [Wire identity and public keys](wire.md#identity-and-public-keys).

Wire receiver coverage: WebAuthn distinguishes structural errors from skipped
URI strings without performing Related Origins authorization; GPC independently
assesses support and last-update date while preserving raw members. All profiles
share these receiver semantics. See [scope and date limitations](wire.md#webauthn-and-gpc-receiver-interpretation).

[Terraform discovery](standards/terraform.json.md#wire-reading-scope) validates
versioned service-map references, not Module/Provider Registry API semantics.
Wire preserves future versions and families with scope warnings. Login v1
endpoint requirements follow default/explicit `authz_code`; future grants are
uninterpreted. Publication authors authorization code login only.
