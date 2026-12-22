# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project follows [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

- Support ORD 1.18.0 configuration at `/.well-known/open-resource-discovery` (L2).
- Support traffic advice for prefetch proxies at `/.well-known/traffic-advice` (L2).
- Support Terraform remote service discovery and login metadata at `/.well-known/terraform.json` (L2).
- Support Tor relay RSA fingerprints and Ed25519 public master keys under `/.well-known/tor-relay/` (L2).
- Support Internet Computer custom domains at `/.well-known/ic-domains` (L2).
- Support CSV metadata location templates at `/.well-known/csvm` (L2).

- Support RFC 7072 reputation query templates at `/.well-known/repute-template` (L2).

- Support RFC 9511 probe descriptions at `/.well-known/probing.txt` (L2).

- Publish ordered JournalList trust.txt declarations (L2).

- Validate and publish operator-supplied EFF DNT policy files at dnt-policy.txt (L1).

- Add application-authorized STUN key delivery over mutual TLS.

- Validate and publish deprecated TPCD grace period JSON files.

- Validate and publish deprecated Related Website Set files for primary and member sites.

- Publish supplied Privacy Sandbox attestation JSON unchanged with a deprecation warning.

- Publish supplied MUD JSON files at the withdrawn mud path with a validation warning.

- Publish the Historic HTTP opportunistic encryption origin list with a withdrawal warning.

- Register Thread as an external service without a local route or document.

- Describe external CoRE Resource Directory simple registration and reject HTTP providers under `rd`.

- Serve origin-bound pki-validation proofs and checked 307 redirects.

- Add OHTTP gateway discovery, application handling and HTTP 307 redirects.

- Resolve RFC 6920 names with digest verification and safe redirects.

- Describe external Mercure hubs and validate their transport policy.

- Describe external MASQUE UDP and IP paths and validate transport policy.

- Add opt-in Looking Glass v1 routing and JSend validation for application handlers.

- Serve application-owned WebRTC IdP proxy scripts or fixed HTTPS redirects.

- Add HOBA POST services with registration checks, logout, uncached challenges and local redirects.

- Resolve RDF Skolem IRIs through a genid handler or a checked redirect.

- Add EST enrollment handlers, CA labels and HTTPS redirects.

- Catalog external EDHOC key exchange and reject HTTP routes.

- Describe external DOTS signaling and reject HTTP routes under its prefix.

- Add an opt-in cyclic trigger POST service with redacted JSON faults.

- Catalog the external CoAP-EAP trigger and reject HTTP and file publication.

- Describe external CoAP over WebSockets and validate handshake upstreams.

- Add CMP HTTP dispatch, profile routes and temporary redirects.

- Dispatch BRSKI operations to application handlers and support voucher request delegation.

- Describe external BACnet/WS discovery and check its public port.

- Serve exact appspecific names from supplied files, application stores or HTTPS redirects.

- Serve ACME HTTP-01 from an origin-scoped store or delegate to a fixed origin.

### Fixed

- Reject removal dates containing null bytes with the same CSV exception as
  other invalid dates. Keep archive row checks compatible with PHPStan 2.3.

### Changed

- Centralize document definitions while preserving the Standard and Route APIs
  and configuration order. Validation warns when a document's IANA registration
  is deprecated, obsoleted or removed from the bundled snapshot.

### Added

- Dispatch BRSKI operations to application handlers and support voucher request delegation.

- Add origin-bound service providers, validated path templates, bounded request bodies and binary response policies.
- Report IANA coverage by suffix, expose handling kinds and withdrawal status,
  and retain removed registrations for existing configurations. Check new
  coverage gaps separately during release qualification.
- Check the generated README catalog, index and guide files during `composer qa`.
- Configure and assess CalDAV, CardDAV and change-password redirects alongside documents. The mixed authoring schema describes redirect settings. WebFinger configuration reports `application_service_required`.

## [0.1.0] - 2026-12-04

First public release of Alianet Well-Known.

### Added

- Dispatch BRSKI operations to application handlers and support voucher request delegation.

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
- Linux qualification across PHP 8.3–8.6.
- Composer PSR-4 autoloading.

### Limitations

- Publication support covers documented standard profiles rather than complete protocol implementations.
- Remote resource inspection, network discovery, cryptographic trust verification and vendor acceptance verification are outside the Core scope.
- Framework integrations are distributed separately.
- Static filesystem publication requires trusted, cooperative local filesystem roots.

See the [release notes](docs/release-notes/0.1.0.md) and
[supported profiles](docs/release-scope-0.1.0.md) for additional information.
