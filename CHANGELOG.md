# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project follows [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

- Add opt-in [GNAP discovery for resource servers](docs/standards/gnap-as-rs.md).

- Add opt-in [ETSI NFV OAuth server metadata](docs/standards/nfv-oauth-server-configuration.md).

- Support opt-in RFC 9578 publication of the [Privacy Pass issuer directory](docs/standards/private-token-issuer-directory.md).

- Support byte-preserving OpenID Federation Entity Configuration publication with dynamic tenant paths, structural checks for hints, metadata and trust mark entries, and dynamic expiry.

- Add opt-in [DID Configuration](docs/standards/did-configuration.json.md) for domain linkage credentials with extensible context URI and type lists.

- Add opt-in [SSF 1.0 transmitter metadata](docs/standards/ssf-configuration.md) with final and Implementer's Draft version labels.
- Add opt-in [UMA 2.0 discovery](docs/standards/uma2-configuration.md) with issuer-relative routing.

- Add opt-in [SD-JWT VC issuer metadata](docs/standards/jwt-vc-issuer.md) with inline or referenced public keys.

- Offline Wire v1 parsing: bounded, lossless JSON trees, 27 JSON document
  profiles, 11 text profiles and explicit opaque-file retention. Preserve
  unknown fields and number lexemes without fetching linked resources.
- Separate parse outcomes, source diagnostics and exact local identity
  comparison. Parsing establishes neither trust nor protocol authorization.
- Response header requirements for successful document GETs across all 41
  document standards, with explicit single-value/list and case comparison.
- Structurally assessed JWKS candidates and independent GPC support/date
  assessments alongside the original JSON tree; explicit safe diagnostic export.

### Changed

- `ParseContext` now permits omitted evaluation time and specification revision;
  both properties are nullable informational metadata. Wire version defaults to
  1. Future positive versions return Unsupported before representation checks
  or parsing, after the input byte ceiling. Existing argument order is retained.
- `HeaderRule` appends an optional `comparison` argument and exposes
  `matchesValues()` for already parsed tokens. Custom rules must select exact
  comparison or list containment when appropriate.
- `ParseResult` appends optional assessment arguments and adds `jwkSet()`,
  `gpc()` and `safeDiagnostics()`. Its debug view now shows safe outcome and
  diagnostic summaries. New diagnostic enum cases require exhaustive consumers
  to be updated; `line_bytes_limit` remains reserved with no independent ceiling.
- Split internal JSON profile families and share matching authoring/reader
  grammars while preserving distinct publication policies.

### Fixed

- Tightened OAuth authorization server and OpenID Connect discovery validation
  in every profile. Existing configurations with malformed `scopes_supported`
  entries now fail before publication. Replace space-separated scopes with
  separate array entries. Protected resource metadata, Wire and all three
  authoring schemas use the same token syntax.

- Bound aggregate base58 conversion work and use linear private-PEM marker
  scanning, including decoded JSON member names and opaque identity extensions.
  Secret findings and exhausted budgets never expose a model.
- Enforce Multikey material lengths and RSA DER structure for the documented
  23 public codecs. Support the larger fixed formats within a 3544-character
  text ceiling and the unchanged shared work budget; no mathematical key
  validity or cryptographic suitability is asserted.
- Reject duplicate DID definitions and conflicting cross-collection methods;
  enforce absolute DID URL identifier roles and safe did:web DNS authorities,
  encoded ports and path segments in every validation profile.
- Preserve readable JWKS sets when individual public keys are unsupported or
  incomplete, excluding them from assessed candidates with warnings. Recognized
  private or symmetric material still invalidates the entire document.
- Apply receiver semantics to WebAuthn skipped strings and unknown GPC members.
  Preserve future Terraform service references and grants with scope warnings;
  require login endpoints only for default or explicit `authz_code`.
- Identify missing known fields with fixed diagnostic messages without copying
  input names or values. Document debug/export boundaries and consumer duties
  for untrusted security.txt Contact links.

See the [Wire scope, examples and migration boundaries](docs/wire.md),
[public API](docs/public-api.md#unreleased-wire-api) and
[unreleased scope matrix](docs/release-scope-unreleased.md).

## [0.2.0] - 2026-12-22

The resource catalog grows from 28 to 67 profiles. All endpoints remain opt-in.

### Added

- Configure and assess CalDAV, CardDAV and change-password redirects alongside
  documents. Export a mixed authoring schema with redirect settings.
- Register HTTP service providers per origin with validated path templates,
  bounded request bodies and binary response policies.
- Serve ACME HTTP-01 challenges, application-specific files and PKI validation
  proofs from local stores or delegate requests to configured targets.
- Dispatch BRSKI, CMP and EST operations to application handlers. Support HOBA,
  WebRTC IdP proxies and application-authorized STUN key delivery over mutual TLS.
- Handle cyclic triggers, RDF Skolem IRIs, Looking Glass queries, RFC 6920 named
  objects with digest checks, and OHTTP gateway discovery and requests.
- Describe external BACnet/WS, CoAP over WebSockets, CoAP-EAP, DOTS, EDHOC,
  MASQUE, Mercure, CoRE Resource Directory and Thread services.
- Publish ORD 1.18.0 configuration, traffic advice, Terraform discovery,
  Internet Computer domains, CSVW metadata templates and both Tor relay key files.
- Publish RFC 7072 reputation templates, RFC 9511 probe descriptions,
  JournalList trust declarations and supplied EFF DNT policy files.
- Support legacy HTTP opportunistic encryption, MUD, Privacy Sandbox
  attestations, Related Website Sets and TPCD grace period files with warnings.
- Report coverage by IANA suffix, expose resource handling kinds and retain
  removed registrations with their first observed removal date.

### Changed

- Refresh the offline IANA snapshot with `jwt-vc-issuer`. Core handles 58 of
  108 registrations. Release checks flag changes to the remaining backlog.
- Centralize document definitions and encoders while preserving configuration
  order. Validation warns about deprecated, obsolete and removed registrations.
- Check the generated catalog and guides during QA. Support PHP_CodeSniffer 4
  alongside 3 and report test coverage to Codecov in CI.

### Fixed

- Report removal dates containing null bytes through the same CSV exception as
  other invalid dates.

See the [upgrade notes](docs/release-notes/0.2.0.md) and
[profile matrix](docs/release-scope-0.2.0.md).

## [0.1.0] - 2026-12-04

First public release of Alianet Well-Known.

### Added

- Framework-independent PHP library for working with well-known URIs.
- Offline IANA Well-Known URI registry containing 107 registered entries and six separately maintained vendor/convention additions (113 default registry entries).
- Resource capability catalog with 28 entries: 23 document profiles, four route-only profiles and one historical catalog-only entry.
- Registry lookup, searching, categorization and application-defined extensions.
- Document configuration, validation and rendering.
- Machine-readable authoring schema.
- Static publication planning and filesystem generation.
- Dry-run support, conflict detection and ownership tracking.
- Framework-neutral HTTP endpoint resolution.
- Origin-aware endpoint configuration and publication assessment.
- HTTP response policies, including content types, cache headers, CORS and HEAD handling.
- Strict, development and testing validation profiles.
- Support for documented publication profiles including security.txt, WebFinger, OpenID Connect discovery, OAuth metadata, MTA-STS, WebAuthn, Matrix, Nostr, Apple Associated Domains and Android Digital Asset Links.
- Individual documentation and configuration examples for supported standards.
- Offline IANA registry verification and synchronization tooling.

### Security characteristics

- All managed endpoints are disabled by default.
- Strict validation is enabled by default.
- No network requests are performed by the Core library.
- No third-party runtime libraries are required.
- Static publication includes ownership tracking, filesystem conflict detection and protection of unmanaged files.
- Private state must be stored outside the public document root.
- Public key document validation rejects supported private key material.
- Explicit security boundaries and operator responsibilities are documented.

### Compatibility

- PHP 8.3 and later within the PHP 8.x series.
- Framework-independent runtime.
- Native Windows and macOS qualification across PHP 8.3–8.6.
- Linux qualification across PHP 8.3–8.5.
- Composer PSR-4 autoloading.

### Limitations

- Publication support covers documented standard profiles rather than complete protocol implementations.
- Remote resource inspection, network discovery, cryptographic trust verification and vendor acceptance verification are outside the Core scope.
- Framework integrations are distributed separately.
- Static filesystem publication requires trusted, cooperative local filesystem roots.

See the [release notes](docs/release-notes/0.1.0.md) and
[supported profiles](docs/release-scope-0.1.0.md) for additional information.
