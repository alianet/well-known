# ADR 0002 — Concrete resource capabilities

**Status** Accepted and implemented.

Concrete resource IDs identify supported publication profiles and the historical Sign in with Apple entry. Use `ResourceCatalog::get()` for an exact concrete ID and `Registry::get()` for an exact suffix in the bundled IANA and vendor catalog. The catalog API reads in-memory definitions. Registry status and provenance come from the offline registry snapshot. The descriptor carries the optional IANA suffix used to join these APIs.

| Field | Authority |
| --- | --- |
| Concrete ID and managed availability | `Standard` provides static documents. `Route` supplies HTTP coverage and differentiates redirects from dynamic delivery. The catalog adds the historical L0 record. |
| Base path and path strategy | `Standard` and its identifier placement rule, with fixed paths for HTTP-only and historical resources. `PublicationPlan` limits static OAuth and OpenID discovery to root identifiers. |
| Origin, methods and HTTP response | `ResourceCapability::publicationOriginIssue()` delegates to `PublicationPolicy`. `httpMethods()` delegates to `Route`. The descriptor's `httpRoute` is the response policy key used by `Endpoint` and `EndpointResolver` for response headers, status, CORS and HEAD. |
| Media type | `Standard::mediaType()` for documents and the shared WebFinger route constant for JRD. Redirects and the historical entry declare no document media type. |
| Classification, specification baseline and authoring scope | Curated concrete resource metadata. Specification links and version descriptions document the reviewed publisher subset. Validators, renderers and publication policies enforce runtime requirements. |
| Implementation and consumer levels | L1 covers the two opaque Apple Pay profiles, L2 covers the other document profiles, L3 covers HTTP-only profiles and L0 covers the historical profile. C0 denotes catalog metadata. The catalog reserves C1 for bounded fetch or response handling, C2 for offline parsing with a typed reader and C3 for specification-aware discovery. |
| Adapter availability | CLI exposes the static workflow. Symfony Bundle exposes supported managed modes and provides `external` for unmanaged deployment ownership, including configuration IDs outside the concrete catalog. External ownership creates neither a route nor a file. |

`matrix` links to two concrete resources, `matrix/client` and `matrix/server`. Its registry suffix has no concrete publication descriptor. `jwks.json` is a local convention for a JWK Set format. The two Apple Pay proof names remain distinct static and dynamic profiles. The historical Sign in with Apple filename has no managed modes.

The enum cases, existing methods and `EndpointDefinition` interface stay compatible. CLI keeps exact suffix lookup by default and adds an explicit capability option. Its full template uses the catalog's static document projection when supported by the installed Core. Named profiles continue to express a curated selection. The generated Symfony Bundle table projects Core capabilities with Bundle ownership semantics. Bundle validation and routing still use their existing configuration and factories.

The shared HTTP response policy uses the existing route key. Machine-readable authoring schemas describe supported configuration fields. Consumer levels describe the scope of resource consumption capabilities. Publisher validation and opaque proof rendering leave all current consumer levels at C0.
