# Publication origin and validation profiles

Supply the public origin explicitly from deployment configuration. It is the
scheme, host and effective port of the address clients use. Use an HTTP or
HTTPS URL with an ASCII hostname, IPv4 address or bracketed IPv6 address.
Examples include `http://localhost:8085`, `http://127.0.0.1:8080`,
`http://[::1]:8080`, `http://app.test`, `http://web:80`,
`https://dev.example.com:8443` and `https://example.com`. Omit credentials,
paths (including a trailing slash), queries and fragments. Prefer lowercase
canonical URLs in configuration.

`Origin::fromString()` checks syntax. Origin identity consists of scheme,
host and effective port. Routing, identifier and anchor origin binding,
and manifest ownership recognize equivalent IPv6 spellings and explicit
default ports. Configuring equivalent origins as separate scopes fails.
IPv4 and IPv4-mapped IPv6 remain distinct. `Origin::key()` includes the
effective port. `Origin::canonical()` displays the normalized host and
omits the default port. The public `host` property retains the lowercased
input host spelling. Recompute any cached origin keys after upgrading.

OAuth and OpenID identifiers and API Catalog anchors are rendered verbatim,
including the anchor in the API Catalog Link header. If security.txt supplies
Canonical entries, one must match the configured publication URL exactly.

Existing version 1 static manifests are read using the same origin
comparison. Preview and no-op generation leave existing manifests alone.
An ordinary generate or clean operation that changes owned entries writes
the current plan's origin spelling under the publication lock. For rollback
to older Core versions, configure the IPv6 spelling in the current manifest
or roll back the publication files and manifest together from the same
snapshot. Keep the public root and private state directory paired.

| Profile | Publication policy |
| --- | --- |
| `strict` | Default. Applies the corresponding production publication policy below. |
| `development` | Allows local HTTP(S) publication origins subject to endpoint-specific host constraints. A departure from strict origin policy is a warning in the Core origin diagnostic and CLI validation. |
| `testing` | Applies the same publication policy as development. |

| Endpoint | Strict publication origin | Basis |
| --- | --- | --- |
| [`security.txt`](standards/security.txt.md#publication-origins) | HTTPS with DNS names or IP literals on any valid port | RFC 9116 §3. Static and dynamic. Development and testing accept HTTP origins with warnings. |
| `assetlinks.json` | HTTPS with a qualified DNS name, including non-default ports | [Android App Links](https://developer.android.com/training/app-links/configure-assetlinks), [Digital Asset Links specification](https://github.com/google/digitalassetlinks/blob/master/well-known/details.md). The library publishes for Android App Links. |
| [`gpc.json`](standards/gpc.json.md#publication-origins) | HTTPS with DNS names or IP literals on any valid port | Library deployment policy for static and dynamic publication. The W3C draft derives discovery from the origin. |
| [`http-opportunistic`](standards/http-opportunistic.md) | HTTP with a matching origin in the array | RFC 8164 §2.3. All profiles retain origin binding and the withdrawal warning. |
| [MTA-STS](standards/mta-sts.txt.md#publication-origins) | HTTPS on effective port 443 at `mta-sts.<public-style DNS domain>` | Static and dynamic. Development and testing accept valid preview origins with warnings. |
| `apple-app-site-association` | HTTPS on port 443 with a qualified DNS name | [Apple TN3155](https://developer.apple.com/documentation/technotes/tn3155-debugging-universal-links) |
| [`apple-developer-merchantid-domain-association`](standards/apple-developer-merchantid-domain-association.md) | HTTPS on port 443 with a qualified DNS name | [Apple merchant domain verification](https://developer.apple.com/documentation/applepaywebmerchantregistrationapi/preparing-merchant-domains-for-verification) |
| [`apple-developer-merchantid-domain-association.txt`](standards/apple-developer-merchantid-domain-association.txt.md) | HTTPS on port 443 with a qualified DNS name | [Apple TN3103](https://developer.apple.com/documentation/technotes/tn3103-apple-pay-on-the-web-troubleshooting-guide) |
| [SD-JWT VC issuer](standards/jwt-vc-issuer.md) | HTTPS issuer and JWK Set URL | Draft 28 §§3–4. Development and testing accept HTTP with warnings. |
| [SSF](standards/ssf-configuration.md) | HTTPS issuer and endpoints | Development and testing accept HTTP issuers with warnings. |
| [NFV OAuth](standards/nfv-oauth-server-configuration.md) | HTTPS issuer and endpoints | Development and testing allow HTTP issuers with warnings. Service URLs still require HTTPS. |
| [GNAP](standards/gnap-as-rs.md) | HTTPS endpoints and a grant request URL on the publication origin | RFC 9767 §3.1. Development and testing allow HTTP with warnings. Origin matching still applies. |
| [Privacy Pass issuer directory](standards/private-token-issuer-directory.md) | HTTPS origin and an HTTPS or relative request URL | RFC 9578 §4. Development and testing allow HTTP with warnings. |
| [UMA 2.0](standards/uma2-configuration.md) | HTTPS issuer and claims endpoint | UMA Grant §2. Development and testing accept HTTP issuers with warnings. |
| [OAuth authorization server](standards/oauth-authorization-server.md#publication-origins) | HTTPS on the configured issuer origin, with DNS names or IP literals on any valid port | RFC 8414 §§2–3. Development and testing accept HTTP with warnings. |
| [OAuth protected resource](standards/oauth-protected-resource.md#publication-origins) | HTTPS on the resource origin, with DNS names or IP literals on any valid port | RFC 9728 §§1.2 and 3. Development and testing accept HTTP with warnings. |
| [OpenID Connect discovery](standards/openid-configuration.md#publication-origins) | HTTPS on the issuer origin, with DNS names or IP literals on any valid port | OpenID Connect Discovery §§3–4. Development and testing accept HTTP publication origins and issuers with warnings. |
| [OpenID Federation](standards/openid-federation.md) | HTTPS at the entity origin, including non-default ports and dynamic tenant paths | OpenID Federation 1.0 §9. Development and testing allow HTTP with warnings. |
| [`jwks.json`](standards/jwks.json.md) | HTTPS | Library deployment policy for this path. [RFC 7517](https://www.rfc-editor.org/rfc/rfc7517.html) |
| [WebAuthn](standards/webauthn.md#publication-origins) | HTTPS on effective port 443 at a public-style DNS name for the RP ID | Static and dynamic. Development and testing accept valid preview origins with warnings. |
| `agent-card.json` | HTTPS | Library policy follows the A2A discovery URL. [A2A §8.2](https://a2a-protocol.org/latest/specification/#82-discovery-mechanisms) |
| `api-catalog` | HTTPS on the catalog anchor origin | [RFC 9727 §2](https://www.rfc-editor.org/rfc/rfc9727.html#section-2) |
| [`funding-manifest-urls`](standards/funding-manifest-urls.md#publication-origins) | HTTPS with DNS names or IP literals on any valid port | Library deployment policy for static and dynamic publication. The publisher allows HTTP and HTTPS proof URLs. |
| [NodeInfo](standards/nodeinfo.md#publication-origins) | HTTPS with DNS names or IP literals on any valid port | Static and dynamic library policy. Local profiles allow HTTP discovery and schema URLs with warnings. |
| [nostr.json](standards/nostr.json.md#publication-origins) | HTTPS on effective port 443 at a qualified public-style DNS name | NIP-05 discovery and the offline library host policy. Development and testing accept valid preview origins with warnings. |
| [DID Configuration](standards/did-configuration.json.md) | HTTPS and matching credential origins | HTTP allowed with a warning. Origin matching and validity dates still apply. |
| [did.json](standards/did.json.md#publication-origins) | HTTPS at a qualified public-style DNS name, including DID-encoded custom ports | Local profiles allow local DNS and HTTP. IP literals fail in all profiles. [did:web method](https://w3c-ccg.github.io/did-method-web/#read-resolve) |
| `atproto-did` | HTTPS on port 443 at a production handle domain | [AT Protocol handle resolution](https://atproto.com/specs/handle#https-well-known-method) |
| [`tdmrep.json`](standards/tdmrep.json.md#publication-origins) | HTTP(S) on the content origin with DNS names or IP literals on any valid port | Static and dynamic. All three profiles use the same policy. |
| [`microsoft-identity-association.json`](standards/microsoft-identity-association.json.md#publication-origins) | HTTPS on port 443 at a qualified public-style DNS name | Static and dynamic. Development and testing allow valid local origins with warnings. Live verification requires the configured publisher domain. |
| [Change password](standards/change-password.md) | HTTPS with DNS names or IP literals on any valid port | Library deployment policy for redirect mode. The draft derives discovery from a potentially trustworthy origin. [W3C Working Draft §3](https://www.w3.org/TR/change-password-url/#semantics) |
| [CalDAV](standards/caldav.md) | HTTPS with DNS names or IP literals on any valid port | Library deployment policy for redirect mode. RFC 6764 defines TLS and non-TLS discovery. [RFC 6764 §§3–5](https://www.rfc-editor.org/rfc/rfc6764.html#section-3) |
| [CardDAV](standards/carddav.md) | HTTPS with DNS names or IP literals on any valid port | Library deployment policy for redirect mode. RFC 6764 defines TLS and non-TLS discovery. [RFC 6764 §§4–6](https://www.rfc-editor.org/rfc/rfc6764.html#section-4) |
| [WebFinger](standards/webfinger.md#publication-origins) | HTTPS with DNS names or IP literals on any valid port | Dynamic only. Development and testing accept HTTP origins with warnings. |
| [Matrix client](standards/matrix-client.md#publication-origins) | HTTPS on port 443 at a DNS name or IP literal | Static and dynamic. Local profiles allow nonstandard preview origins. |
| [Matrix server](standards/matrix-server.md#publication-origins) | HTTPS on port 443 at a DNS name | Static and dynamic. Local profiles allow nonstandard preview origins. |

HTTPS rows allow valid non-default ports and origin host types unless the row
specifies a port or host type. A qualified DNS name check is syntactic.
Actual DNS resolution, ownership, tenant configuration and certificate validity
are deployment checks. AT Protocol additionally filters reserved suffixes.
For Apple verification the strict policy follows the vendor's documented
deployment URL and keeps the qualified-name constraint.

A preview can serve the metadata locally. External agents, browsers, and
discovery clients still apply their own TLS, identity and network rules.
HTTP previews of OAuth and OpenID identifiers, catalog anchors and
security.txt canonical entries use explicitly configured HTTP values.
OAuth service endpoints, redirect destinations and WebAuthn related origins
follow their own field and destination validation. Matrix base URLs allow HTTP
with a warning in development and testing.
HTTP DAV previews can point to safe root-relative paths.

Use [publication assessment](publication-assessment.md) for mode-aware diagnostics
and strict preview deviations. Use `Standard::validate()` for document diagnostics,
`Standard::publicationPath()` for origin binding, and
`Standard::publicationOriginIssue()` for the origin diagnostic. Pass the same
profile to validation, rendering and publication. Static and dynamic
publication apply the same policy for supported document endpoints.

```php
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\StaticPublishing\PublicationPlan;

$plan = PublicationPlan::fromConfiguration(
    $configuration,
    'http://localhost:8085',
    profile: ValidationProfile::Development,
);
```

An HTTPS-terminating reverse proxy can speak HTTP to the application while
preserving the configured public HTTPS origin. Use the framework's trusted
proxy configuration to retain the public request origin. Tenant selection
uses the configured origin allowlist.
