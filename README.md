# Alianet Well-Known

`alianet/well-known` is a framework-agnostic PHP library for publishing
well-known URIs. It requires PHP 8.3 or later within PHP 8.x
and uses the `Alianet\WellKnown` PSR-4 namespace.


[![Latest Version](https://img.shields.io/packagist/v/alianet/well-known)](https://packagist.org/packages/alianet/well-known)
[![Total Downloads](https://img.shields.io/packagist/dt/alianet/well-known)](https://packagist.org/packages/alianet/well-known)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![PHP Version](https://img.shields.io/badge/PHP-%5E8.3-777BB4?logo=php&logoColor=white)](https://www.php.net/)

[![Tested PHP Versions](https://img.shields.io/badge/PHP%20tested-8.3--8.6-brightgreen)](https://github.com/alianet/well-known/actions)
[![Platforms](https://img.shields.io/badge/Platforms-Linux%20%7C%20Windows%20%7C%20macOS-blue)](https://github.com/alianet/well-known/actions)
[![CI](https://github.com/alianet/well-known/actions/workflows/ci.yml/badge.svg)](https://github.com/alianet/well-known/actions/workflows/ci.yml)
[![Platform Qualification](https://github.com/alianet/well-known/actions/workflows/platform-qualification.yml/badge.svg)](https://github.com/alianet/well-known/actions/workflows/platform-qualification.yml)


![Runtime Dependencies](https://img.shields.io/badge/Runtime%20dependencies-0-brightgreen)
![Framework Agnostic](https://img.shields.io/badge/Framework-agnostic-blue)

The [offline JSON and text parsers](docs/wire.md) read bounded input without enabling publication or making network requests. Use [JsonDocumentParser](docs/wire.md#json-document-profiles) to check a specific JSON resource.

## Installation and first document

Install the library with Composer:

```sh
composer require alianet/well-known
```

Follow the [runnable Core-only quick start](docs/quick-start.md) for a complete
example and development setup using a local source checkout.

Runtime requirements are PHP ^8.3 and ext-date, ext-filter, ext-hash, ext-json,
ext-pcre and ext-random. There are no third-party runtime libraries.
Core does not require the separately distributed CLI or Symfony Bundle.
The library was tested natively on Windows and macOS with PHP 8.3–8.6 using
lowest and latest dependencies, and on Linux with PHP 8.3–8.6. Filesystem publication requires
local locking, hardlinks and atomic replacement under trusted cooperative roots.
Arbitrary network filesystems and unsupported Windows reparse types are outside
the supported filesystem scope.
It neither loads YAML nor installs web routes; adapters own trusted request mapping
and response emission. All endpoints are disabled until explicitly enabled.

Read the [supported publication profiles](docs/release-scope-0.2.0.md),
[validation profiles](docs/validation-profiles.md), [roadmap](docs/roadmap.md)
and [security policy](SECURITY.md). Core performs no network requests,
signature verification or trust/ownership assurance. Rendering is not proof
of protocol interoperability or vendor acceptance.

## Key features

- Offline IANA registry with search, categories and application extensions.
- Typed document authoring, validation, rendering and editor schemas.
- Static publication plans, previews, ownership tracking and conflict checks.
- Framework-neutral HTTP results with origin isolation and per-resource policies.
- Origin-bound HTTP services and configurable redirects.
- Strict production validation and explicit development/testing profiles.
- Unreleased [bounded offline Wire readers](docs/wire.md) and document GET
  header rules, with a separate [reader scope matrix](docs/release-scope-unreleased.md).

## Quick start

After installing, create a disclosure contact document:

```php
<?php

require __DIR__ . '/vendor/autoload.php';

$document = \Alianet\WellKnown\Document\Standard::Security->provide([
    'contact' => ['mailto:security@example.com'],
    'expires' => (new DateTimeImmutable('+30 days'))->format('Y-m-d\TH:i:s\Z'),
]);
```

This creates a document only. The [complete quick start](docs/quick-start.md)
shows publication assessment, static planning and HTTP rendering with an explicit
trusted origin. Review contacts and expiry before enabling an endpoint.

## Documentation

Start with [documents](docs/documents.md), [static publishing](docs/static-publishing.md)
and [HTTP discovery](docs/http.md). See the [profile matrix](docs/release-scope-0.2.0.md),
[public API](docs/public-api.md), [authoring schema](docs/authoring-schema.md) and
[validation profiles](docs/validation-profiles.md) for integration contracts.

## Supported Well-Known URIs

<!-- BEGIN GENERATED STANDARD CATALOG -->

[Browse the standard guides](docs/standards/README.md) · [Complete registry catalog](docs/registry.md)

Publication is opt-in. Core levels describe catalog entries (L0), proof publication (L1), validated and rendered documents (L2), and HTTP lookups or redirects (L3). Consumer level C0 records catalog metadata for offline consumers.

Unreleased [Wire readers](docs/wire.md) add bounded offline JSON/text parsing and document GET header rules. See the [reader scope matrix](docs/release-scope-unreleased.md); publication and consumer levels below are unchanged.

The registry also lists resources without a publication profile. Each of `matrix` and `tor-relay` has two supported paths below. Neither base path has an endpoint.

OAuth and OpenID Connect discovery support static publication for root identifiers. Identifiers with path segments require an HTTP adapter. Server, provider and protected resource metadata require one RFC 6749 scope token per `scopes_supported` entry.

### Security and privacy

| URI | Purpose | Core level | Consumer level | Publication | Authoring | Guide |
| --- | --- | --- | --- | --- | --- | --- |
| `/.well-known/brski/{operation}` | Device bootstrapping with application-managed vouchers. | L3 | C0 | Dynamic, Redirect | Route options | [Guide](docs/standards/brski.md) |
| `/.well-known/change-password` | Password change page discovery. | L3 | C0 | Redirect | Route options | [Guide](docs/standards/change-password.md) |
| `/.well-known/cmp` | Certificate management over HTTP with an application PKI handler. | L3 | C0 | Dynamic, Redirect | Route options | [Guide](docs/standards/cmp.md) |
| `/.well-known/coap-eap` | EAP authentication over CoAP. | L0 | C0 | External | — | [Guide](docs/standards/coap-eap.md) |
| `/.well-known/dnt-policy.txt` | EFF Do Not Track policy commitment. | L1 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/dnt-policy.txt.md) |
| `/.well-known/dots/{operation}` | DDoS mitigation signaling over CoAP. | L0 | C0 | External | — | [Guide](docs/standards/dots.md) |
| `/.well-known/edhoc` | EDHOC key exchange over CoAP. | L0 | C0 | External | — | [Guide](docs/standards/edhoc.md) |
| `/.well-known/est/{operation}` | Certificate enrollment over secure transport with an application handler. | L3 | C0 | Dynamic, Redirect | Route options | [Guide](docs/standards/est.md) |
| `/.well-known/gpc.json` | Global Privacy Control declaration. | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/gpc.json.md) |
| `/.well-known/http-opportunistic` | HTTP origins for opportunistic encryption (Historic). | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/http-opportunistic.md) |
| `/.well-known/mud` | Manufacturer Usage Description file at the withdrawn registration. | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/mud.md) |
| `/.well-known/ohttp-gateway` | Oblivious HTTP key discovery and encapsulated requests. | L3 | C0 | Dynamic, Redirect | Route options | [Guide](docs/standards/ohttp-gateway.md) |
| `/.well-known/privacy-sandbox-attestations.json` | Google Privacy Sandbox attestation file (deprecated). | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/privacy-sandbox-attestations.json.md) |
| `/.well-known/probing.txt` | Network measurement description and contacts. | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/probing.txt.md) |
| `/.well-known/related-website-set.json` | Related Website Set primary or member file (deprecated). | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/related-website-set.json.md) |
| `/.well-known/repute-template` | URI templates for reputation queries. | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/repute-template.md) |
| `/.well-known/security.txt` | Vulnerability disclosure contacts and policy. | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/security.txt.md) |
| `/.well-known/stun-key` | STUN key delivery over mutually authenticated HTTPS. | L3 | C0 | Dynamic | Route options | [Guide](docs/standards/stun-key.md) |
| `/.well-known/tdmrep.json` | Text and data mining reservation rules. | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/tdmrep.json.md) |
| `/.well-known/tpcd/grace-period.json` | Cookie grace period opt-out file (deprecated). | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/tpcd.md) |
| `/.well-known/trust.txt` | JournalList publisher affiliations and disclosures. | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/trust.txt.md) |

### Authentication and identity

| URI | Purpose | Core level | Consumer level | Publication | Authoring | Guide |
| --- | --- | --- | --- | --- | --- | --- |
| `/.well-known/atproto-did` | AT Protocol handle to DID mapping. | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/atproto-did.md) |
| `/.well-known/did-configuration.json` | Domain linkage credentials for decentralized identifiers. | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/did-configuration.json.md) |
| `/.well-known/did.json` | Domain-level did:web identity document. | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/did.json.md) |
| `/.well-known/genid/{id}` | RDF Skolem IRI lookup for replaced blank nodes. | L3 | C0 | Dynamic, Redirect | Route options | [Guide](docs/standards/genid.md) |
| `/.well-known/gnap-as-rs` | GNAP authorization server discovery for resource servers. | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/gnap-as-rs.md) |
| `/.well-known/hoba/{operation}` | Origin-bound authentication with application-managed keys and challenges. | L3 | C0 | Dynamic, Redirect | Route options | [Guide](docs/standards/hoba.md) |
| `/.well-known/idp-proxy/{protocol}` | Application JavaScript for WebRTC identity providers. | L3 | C0 | Dynamic, Redirect | Route options | [Guide](docs/standards/idp-proxy.md) |
| `/.well-known/jwks.json` | Public JSON Web Key Set at a conventional path. | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/jwks.json.md) |
| `/.well-known/jwt-vc-issuer` | SD-JWT VC issuer metadata and public key discovery. | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/jwt-vc-issuer.md) |
| `/.well-known/nfv-oauth-server-configuration` | ETSI NFV OAuth server metadata. | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/nfv-oauth-server-configuration.md) |
| `/.well-known/ni/{algorithm}/{digest}` | Retrieval of public objects by digest. | L3 | C0 | Dynamic, Redirect | Route options | [Guide](docs/standards/ni.md) |
| `/.well-known/nostr.json` | Nostr names, public keys and relay hints with browser CORS. | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/nostr.json.md) |
| `/.well-known/oauth-authorization-server` | OAuth authorization server metadata. | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/oauth-authorization-server.md) |
| `/.well-known/oauth-protected-resource` | OAuth protected resource metadata. | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/oauth-protected-resource.md) |
| `/.well-known/openid-configuration` | OpenID Connect provider discovery. | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/openid-configuration.md) |
| `/.well-known/openid-federation` | Supplied OpenID Federation Entity Configuration JWT. | L1 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/openid-federation.md) |
| `/.well-known/private-token-issuer-directory` | Privacy Pass issuer request URL and public token keys. | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/private-token-issuer-directory.md) |
| `/.well-known/ssf-configuration` | Shared Signals Framework transmitter metadata. | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/ssf-configuration.md) |
| `/.well-known/uma2-configuration` | UMA 2.0 authorization server metadata. | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/uma2-configuration.md) |
| `/.well-known/webauthn` | Related origins for a WebAuthn relying party ID. | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/webauthn.md) |

### Mobile applications

| URI | Purpose | Core level | Consumer level | Publication | Authoring | Guide |
| --- | --- | --- | --- | --- | --- | --- |
| `/.well-known/apple-app-site-association` | Apple Universal Links and other Associated Domains relationships. | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/apple-app-site-association.md) |
| `/.well-known/assetlinks.json` | Digital Asset Links for Android apps and websites. | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/assetlinks.json.md) |

### Domain verification

| URI | Purpose | Core level | Consumer level | Publication | Authoring | Guide |
| --- | --- | --- | --- | --- | --- | --- |
| `/.well-known/acme-challenge/{token}` | ACME HTTP-01 key authorization lookup. | L3 | C0 | Dynamic, Redirect | Route options | [Guide](docs/standards/acme-challenge.md) |
| `/.well-known/apple-developer-merchantid-domain-association` | Apple Pay Web Merchant Registration API proof. | L1 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/apple-developer-merchantid-domain-association.md) |
| `/.well-known/apple-developer-merchantid-domain-association.txt` | Apple Pay merchant portal proof. | L1 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/apple-developer-merchantid-domain-association.txt.md) |
| `/.well-known/appspecific/{name}` | Application files named by reverse DNS. | L3 | C0 | Dynamic, Redirect | Route options | [Guide](docs/standards/appspecific.md) |
| `/.well-known/microsoft-identity-association.json` | Microsoft Entra publisher domain association. | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/microsoft-identity-association.json.md) |
| `/.well-known/pki-validation/{filename}` | Domain control proofs for certificate authorities. | L3 | C0 | Dynamic, Redirect | Route options | [Guide](docs/standards/pki-validation.md) |
| `/.well-known/tor-relay/ed25519-master-pubkey.txt` | Tor relay Ed25519 public master keys. | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/tor-relay.md) |
| `/.well-known/tor-relay/rsa-fingerprint.txt` | Tor relay RSA fingerprints. | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/tor-relay.md) |

### Email and messaging

| URI | Purpose | Core level | Consumer level | Publication | Authoring | Guide |
| --- | --- | --- | --- | --- | --- | --- |
| `/.well-known/matrix/client` | Matrix client discovery with browser CORS and OPTIONS. | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/matrix-client.md) |
| `/.well-known/mta-sts.txt` | SMTP transport security policy. | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/mta-sts.txt.md) |

### Calendars and contacts

| URI | Purpose | Core level | Consumer level | Publication | Authoring | Guide |
| --- | --- | --- | --- | --- | --- | --- |
| `/.well-known/caldav` | CalDAV service URL discovery. | L3 | C0 | Redirect | Route options | [Guide](docs/standards/caldav.md) |
| `/.well-known/carddav` | CardDAV service URL discovery. | L3 | C0 | Redirect | Route options | [Guide](docs/standards/carddav.md) |

### Federation

| URI | Purpose | Core level | Consumer level | Publication | Authoring | Guide |
| --- | --- | --- | --- | --- | --- | --- |
| `/.well-known/matrix/server` | Matrix federation server delegation with a 24-hour publication cache. | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/matrix-server.md) |
| `/.well-known/nodeinfo` | Links to NodeInfo 2.1 server metadata. | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/nodeinfo.md) |
| `/.well-known/webfinger` | Public resource descriptors looked up by URI. | L3 | C0 | Dynamic | Route options | [Guide](docs/standards/webfinger.md) |

### APIs and artificial intelligence

| URI | Purpose | Core level | Consumer level | Publication | Authoring | Guide |
| --- | --- | --- | --- | --- | --- | --- |
| `/.well-known/agent-card.json` | Agent-to-Agent discovery metadata. | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/agent-card.json.md) |
| `/.well-known/api-catalog` | JSON Linkset with a catalog Link on GET and HEAD in dynamic and generated Apache/Nginx hosting. | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/api-catalog.md) |
| `/.well-known/ashrae` | BACnet/WS server discovery. | L0 | C0 | External | — | [Guide](docs/standards/ashrae.md) |
| `/.well-known/coap` | CoAP over WebSockets. | L0 | C0 | External | — | [Guide](docs/standards/coap.md) |
| `/.well-known/csvm` | Ordered URI templates for CSV metadata discovery. | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/csvm.md) |
| `/.well-known/cyclic-trigger/go` | Parameterless activation of an application workload. | L3 | C0 | Dynamic | Route options | [Guide](docs/standards/cyclic-trigger.md) |
| `/.well-known/ic-domains` | Custom domains for an Internet Computer canister. | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/ic-domains.md) |
| `/.well-known/looking-glass/v1/{command}` | Application-provided network diagnostics in JSend JSON. | L3 | C0 | Dynamic, Redirect | Route options | [Guide](docs/standards/looking-glass.md) |
| `/.well-known/masque` | External UDP and IP proxy over HTTP Datagrams. | L0 | C0 | External | — | [Guide](docs/standards/masque.md) |
| `/.well-known/mercure` | External hub for Server-Sent Events and publications. | L0 | C0 | External | — | [Guide](docs/standards/mercure.md) |
| `/.well-known/open-resource-discovery` | ORD document locations and access strategies. | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/open-resource-discovery.md) |
| `/.well-known/rd` | CoRE Resource Directory simple registration over CoAP. | L0 | C0 | External | — | [Guide](docs/standards/rd.md) |
| `/.well-known/terraform.json` | Terraform remote service discovery and login metadata. | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/terraform.json.md) |
| `/.well-known/thread` | External Thread service. The format is not validated. | L0 | C0 | External | — | [Guide](docs/standards/thread.md) |
| `/.well-known/traffic-advice` | Traffic advice for prefetch proxies and other agents. | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/traffic-advice.md) |

### Open source and funding

| URI | Purpose | Core level | Consumer level | Publication | Authoring | Guide |
| --- | --- | --- | --- | --- | --- | --- |
| `/.well-known/funding-manifest-urls` | Links to project funding manifests. | L2 | C0 | Static, Dynamic | Fields | [Guide](docs/standards/funding-manifest-urls.md) |

### Legacy and catalog-only resources

| URI | Purpose | Core level | Consumer level | Publication | Authoring | Guide |
| --- | --- | --- | --- | --- | --- | --- |
| `/.well-known/apple-developer-domain-association.txt` | Legacy Sign in with Apple association filename. | L0 | C0 | Catalog only | — | [Guide](docs/standards/apple-developer-domain-association.txt.md) |

<!-- END GENERATED STANDARD CATALOG -->

## Registry

The [well-known URI catalog](docs/registry.md) loads the bundled IANA snapshot
offline. Every entry is at support level L0 (catalog metadata only).

```php
use Alianet\WellKnown\Registry\Category;
use Alianet\WellKnown\Registry\Entry;
use Alianet\WellKnown\Registry\Registry;

$registry = Registry::default();
$entry = $registry->get('security.txt'); // Entry or null
$matches = $registry->search('oauth'); // Case-insensitive suffix substring
$security = $registry->byCategory(Category::Security);

$registryWithExtensions = Registry::default([
    new Entry('example-service', Category::Discovery, ''),
]);
```

Lookups use the exact, case-sensitive suffix. Lists are sorted by suffix.
IANA entries keep the original status and registration metadata. Vendor and
application extensions have a null IANA status. A duplicate suffix throws
an exception. Categories are curated locally, with `Other` as the fallback.

## Documents

[Configure and render documents](docs/documents.md) with the PHP document API.
The profile matrix lists the supported authoring profiles. Every endpoint is disabled by
default.

## Static publishing

[Plan, preview and publish static files](docs/static-publishing.md) with a
private ownership manifest and conflict checks.

## HTTP discovery

[Resolve and serve discovery endpoints](docs/http.md) with a framework-independent
HTTP engine and explicit per-origin configuration.

## Metadata and verification files

See the [discovery and verification profiles](docs/standards/discovery.md)
for OAuth metadata, OIDC, public JWK Sets, and other discovery resources. The
profile matrix records the available modes and specification limits.

## Configuration authoring metadata

Use the [versioned authoring schema](docs/authoring-schema.md) for offline forms
and JSON or YAML editor validation. For publication eligibility, assess the
document with the selected origin, mode, profile and clock.

## Releases

Review the [changelog](CHANGELOG.md) and the [0.2.0 release notes](docs/release-notes/0.2.0.md).

## Development

```sh
composer install
composer qa
composer validate --strict
composer audit
```

`composer qa` runs strict manifest validation, PHPUnit, PHPStan, PHP_CodeSniffer
and PHP CS Fixer in dry-run mode. Follow [CONTRIBUTING.md](CONTRIBUTING.md)
for individual checks and the Docker workflow. See [SECURITY.md](SECURITY.md)
for reporting security issues.

CI generates Clover coverage with PCOV on PHP 8.3.
It uploads the report to Codecov using the `CODECOV_TOKEN` Actions secret.
Uploads are skipped for fork pull requests and Dependabot runs; upload errors fail CI.

The project is licensed under the [MIT License](LICENSE).

Third-party material retains its original terms; see [third-party notices](THIRD-PARTY-NOTICES.md).

See the [public API boundary and pre-1.0 change policy](docs/public-api.md) for
supported integration points and compatibility guarantees.

The [Core 0.2.0 feature scope](docs/release-scope-0.2.0.md) records supported profiles, exclusions and the limited Apple Pay scope.

Core documentation can be checked in a standalone checkout with
`php tools/standard-catalog.php --check`. This verifies the Core catalog
section and guide index using only this repository.
Markdown comparisons accept LF and CRLF; protocol and proof bytes are unchanged.
