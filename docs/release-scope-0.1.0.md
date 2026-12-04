# Supported publication profiles in Core 0.1.0

This inventory describes publication profiles, not complete protocol implementations.
Core is offline and framework-neutral, requires PHP ^8.3 and the platform extensions
declared in composer.json, and has no third-party runtime libraries. Every endpoint
is disabled by default. All consumer descriptors remain C0: no remote consumer,
identity verification, cryptographic trust service or vendor acceptance guarantee.

## Concrete profiles

The table is generated from ResourceCatalog and AuthoringSchema. Each linked guide defines the
supported fields, requirements, exclusions and operator responsibilities. The
specification column pins the implemented profile, not a claim to implement every
optional feature or the newest future revision.

| ID and profile guide | Level | Managed modes | Authoring | Specification baseline |
| --- | --- | --- | --- | --- |
| [`agent-card.json`](standards/agent-card.json.md) | L2 / C0 | static, dynamic | document | A2A v1.0.1 §§4.4, 8.2, 14.3 |
| [`api-catalog`](standards/api-catalog.md) | L2 / C0 | static, dynamic | document | RFC 9727 §§2–4 and RFC 9264 §4.2 |
| [`apple-app-site-association`](standards/apple-app-site-association.md) | L2 / C0 | static, dynamic | document | Apple Associated Domains living docs and TN3155 |
| [`apple-developer-domain-association.txt`](standards/apple-developer-domain-association.txt.md) | L0 / C0 | Catalog only | catalog-only | Apple Sign in with Apple account help, living |
| [`apple-developer-merchantid-domain-association`](standards/apple-developer-merchantid-domain-association.md) | L1 / C0 | static, dynamic | document | Apple Web Merchant Registration living docs |
| [`apple-developer-merchantid-domain-association.txt`](standards/apple-developer-merchantid-domain-association.txt.md) | L1 / C0 | static, dynamic | document | Apple TN3103 living docs |
| [`assetlinks.json`](standards/assetlinks.json.md) | L2 / C0 | static, dynamic | document | Google DAL and Android App Links living docs |
| [`atproto-did`](standards/atproto-did.md) | L2 / C0 | static, dynamic | document | AT Protocol Handle and DID living specs |
| [`caldav`](standards/caldav.md) | L3 / C0 | redirect | adapter-options | RFC 6764 §§3, 5–7 |
| [`carddav`](standards/carddav.md) | L3 / C0 | redirect | adapter-options | RFC 6764 §§4–7 |
| [`change-password`](standards/change-password.md) | L3 / C0 | redirect | adapter-options | W3C WD 2024-06-03 §2 |
| [`did.json`](standards/did.json.md) | L2 / C0 | static, dynamic | document | did:web living method and DID Core 1.0 |
| [`funding-manifest-urls`](standards/funding-manifest-urls.md) | L2 / C0 | static, dynamic | document | Funding Manifest v1.1.0 discovery |
| [`gpc.json`](standards/gpc.json.md) | L2 / C0 | static, dynamic | document | W3C WD 2026-09-24 |
| [`jwks.json`](standards/jwks.json.md) | L2 / C0 | static, dynamic | document | RFC 7517 §§4–5 and algorithm-specific JWA; path is local |
| [`matrix/client`](standards/matrix-client.md) | L2 / C0 | static, dynamic | document | Matrix v1.19 Client-Server discovery |
| [`matrix/server`](standards/matrix-server.md) | L2 / C0 | static, dynamic | document | Matrix v1.19 Server-Server delegation |
| [`microsoft-identity-association.json`](standards/microsoft-identity-association.json.md) | L2 / C0 | static, dynamic | document | Microsoft Entra publisher-domain living docs |
| [`mta-sts.txt`](standards/mta-sts.txt.md) | L2 / C0 | static, dynamic | document | RFC 8461 §§3, 5 |
| [`nodeinfo`](standards/nodeinfo.md) | L2 / C0 | static, dynamic | document | NodeInfo protocol 2.1 discovery |
| [`nostr.json`](standards/nostr.json.md) | L2 / C0 | static, dynamic | document | NIP-05 living specification |
| [`oauth-authorization-server`](standards/oauth-authorization-server.md) | L2 / C0 | static, dynamic | document | RFC 8414 §§2–3 and applicable registered metadata |
| [`oauth-protected-resource`](standards/oauth-protected-resource.md) | L2 / C0 | static, dynamic | document | RFC 9728 §§2–5 |
| [`openid-configuration`](standards/openid-configuration.md) | L2 / C0 | static, dynamic | document | OIDC Discovery 1.0 errata set 2 §§3–4 |
| [`security.txt`](standards/security.txt.md) | L2 / C0 | static, dynamic | document | RFC 9116 §§2–3 |
| [`tdmrep.json`](standards/tdmrep.json.md) | L2 / C0 | static, dynamic | document | TDMRep v3 Final CG Report 2024-05-10 §6.1 |
| [`webauthn`](standards/webauthn.md) | L2 / C0 | static, dynamic | document | WebAuthn L3 Rec 2026-08-25 §5.11; L4 draft tracked |
| [`webfinger`](standards/webfinger.md) | L3 / C0 | dynamic | adapter-options | RFC 7033 §§4–5, 9 |

The offline IANA snapshot has 107 registrations. Registry::default() has 113
entries including six vendor/convention additions. ResourceCatalog has 28 concrete
profiles: 23 document profiles, four route-only profiles and one historical L0
record. The Matrix registration has two concrete publication subpaths and no base
endpoint. Registry membership alone never enables publication. External ownership
is an adapter option and produces no Core-managed file or route.

## Explicit boundaries

- Apple Pay, both merchant association filenames: L1 publication of supplied text
  only. The local profile accepts a nonempty even-length hexadecimal sequence with
  surrounding ASCII space, tab, CR or LF, at most 65,536 original bytes. Decoded
  private-key markers are rejected. Original accepted bytes are preserved. Other
  artifact encodings are unsupported. Apple documentation establishes the distinct
  workflow paths but does not establish this hexadecimal grammar or size bound.
  No representative original issued artifacts have qualified these restrictions.
  Synthetic tests verify local behavior only.
- AASA: unsigned modern components, appID or appIDs, service lists and supported
  defaults. Legacy paths, activitycontinuation, signed CMS and root fallback are
  excluded. Core does not verify installed app entitlements or Apple acceptance.
- A2A: public unsigned 1.0 JSONRPC card under the pinned v1.0.1 baseline. Core emits
  an empty capabilities object; configurable capabilities, auth declarations,
  extended cards, other bindings and agent operations are excluded.
- DAL: direct Android and web statements only. Includes, relation extensions and
  Dynamic App Links are rejected. No include traversal, certificate ownership
  verification or universal Android App Links guarantee.
- OAuth authorization/resource metadata and OIDC: configured structured subset;
  root identifiers can be static. Identifiers with paths require dynamic serving
  using the standard-specific URI construction. No authorization server, token
  processing, signed metadata or general discovery client.
- security.txt: unsigned structured profile only. No signing, verification or
  supplied signed document support. Dynamic GET/HEAD return empty 503 at expiry;
  static files require operator regeneration before expiry. Persistent workers
  must rebuild their resolver after configuration rotation.
- ATProto: supported local did:plc and hostname-level did:web syntax/publication.
  DID resolution, reverse at:// binding, DNS TXT and remote ownership validation
  are excluded. Local preview acceptance is not identity verification.
- API Catalog: one JSON Linkset context with item links and configured anchor;
  Link on GET/HEAD. Rich relation metadata, negotiation and nested catalogs are
  excluded. Static hosting must emit the response policy supplied by Core.
- NodeInfo exposes discovery links, not the NodeInfo service. did.json covers the
  configured domain-level did:web subset. JWKS publishes public keys without
  proving trust; its filename is a convention. MTA-STS validates local policy,
  not deployed DNS, MX TLS or certificate compliance.
- Additional publication features are outside the current scope. Existing supported
  fields remain included through the linked profiles; no backlog feature is
  implied by a registration, authoring coverage label or roadmap target.

## HTTP and deployment contract

ResourceCatalog exports exact paths, media types and allowed methods. ResponsePolicy
is the shared static/dynamic policy authority. Document routes use GET/HEAD, with
empty HEAD bodies and 405 for unsupported methods. Matrix client also supports
OPTIONS (204). Redirect status is 302 for change-password and 307 for DAV; other
successful resources use 200. CORS `*` applies only to Matrix client, WebFinger,
OAuth server/resource, OIDC, JWKS, did:web and Nostr. Cache is no-store except Matrix
server (86400 seconds), Matrix client (300), and DAV (no-cache). API Catalog adds
its configured Link. Each guide specifies remaining requirements. Static bytes
alone cannot install headers, redirects, request handlers or TLS.

Strict is the production default. Development/testing relax only designated
transport/deployment rules; structural validation, origin isolation, input bounds,
private-key screening and redirect safety remain enforced. HTTP, localhost, IPv4,
IPv6, Docker DNS names and nonstandard ports are supported generically; individual
strict standards can impose narrower rules. Preview success is not compliance.

Use trusted cooperative publication/state directories and ancestors. Arbitrary hostile writers, arbitrary proxy/CDN deployments, live TLS/DNS,
client interoperability and operator policy accuracy are outside local validation.
No runtime registry downloads, target fetching or external probing is performed.

## Maintenance and verification

Changes to src, resources, schema, specification profiles, tools or runtime
requirements require corresponding verification. Rerun catalog/schema/default
checks, the corresponding standard's positive/negative/profile regressions,
publication assessment, static plan and HTTP parity tests, and existing Core QA.
Verify security controls and supported PHP/filesystem behavior, and check
distribution archives, dependencies and advisories. Adapter suites are required
if adapter contracts or integrations change. Documentation changes need catalog,
link and claim review.
