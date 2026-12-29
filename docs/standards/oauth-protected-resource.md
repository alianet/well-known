# OAuth protected resource metadata

Advertise metadata for an OAuth-protected API or service. Clients can discover its identifier, authorization servers and supported access options.

Path `/.well-known/oauth-protected-resource`. **Core level L2**. Static and dynamic publication is opt-in.

## Quick start

Keep the sample disabled in shared configuration. Replace its illustrative values before enabling a real deployment.

```json
{
  "endpoints": {
    "oauth-protected-resource": {
      "enabled": false,
      "mode": "static",
      "resource": "https://api.example.com",
      "resource_name": "Example API",
      "authorization_servers": [
        "https://auth.example.com"
      ],
      "scopes_supported": [
        "books:read"
      ],
      "bearer_methods_supported": [
        "header"
      ]
    }
  }
}
```

Pass the document fields without `enabled` or `mode` as `$fields` in the PHP example. For static files, pass the whole configuration array to the [static publication API](../static-publishing.md).

```php
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Endpoint;

$standard = Standard::OAuthResource;
$origin = 'https://api.example.com';
$profile = ValidationProfile::Strict;
$document = $standard->provide($fields);
$validation = $standard->validate($document, profile: $profile);
if (!$validation->isValid()) {
    throw new InvalidArgumentException($validation->issues[0]->message);
}
$rendered = $standard->render($document, profile: $profile);
$path = $standard->publicationPath($document, $origin, $profile);
$endpoint = Endpoint::discovery($document, $origin, $profile);
```

### Fields

Set `resource` to the canonical resource identifier. Optional fields include `resource_name`, `authorization_servers`, `scopes_supported` and `bearer_methods_supported`. See the metadata matrix below for other fields.

## Development and testing

Use `http://localhost:8085` with the `development` or `testing` profile for local preview. Set `resource` to `http://localhost:8085` and keep the HTTPS service references in this example. Pass the same profile to each Core API in the workflow. See [publication profiles](../validation-profiles.md) for origin rules and diagnostics.

## Example document

Served as `application/json`.

```json
{"resource":"https://api.example.com","resource_name":"Example API","authorization_servers":["https://auth.example.com"],"scopes_supported":["books:read"],"bearer_methods_supported":["header"]}
```

## Specification and coverage

Core provides an opt-in **L2** publisher for unsigned metadata using the
permanent IANA suffix `oauth-protected-resource`. The governing specification
is RFC 9728, Proposed Standard, April 2025. The 2026-12-02 review found no
published updates or matching RFC Editor errata.
[RFC 9728](https://www.rfc-editor.org/info/rfc9728/)
[RFC Editor errata](https://errata.rfc-editor.org/search/?rfc_number=9728)
[IANA Well-Known URIs](https://www.iana.org/assignments/well-known-uris)

## Publication origins

For resource `https://api.example.com:8443/Tenant/`, discovery queries
`https://api.example.com:8443/.well-known/oauth-protected-resource/Tenant`.
The suffix is inserted before the resource path after removing its terminal
slash. An empty path or `/` uses the bare suffix. RFC 9728 also defines
discovery for query-bearing resource identifiers. Core excludes those
identifiers in all profiles.
[RFC 9728 §§1.2 and 3](https://www.rfc-editor.org/rfc/rfc9728.html#section-3)

| Property | Specification and Core policy |
| --- | --- |
| Scheme | HTTPS at the resource origin is required. Strict enforces it. Development and testing accept explicitly configured HTTP with origin and resource warnings. |
| Hostname type | Discovery inherits the resource host. Core accepts ASCII DNS names, including localhost and Docker service names, IPv4, and bracketed IPv6. |
| Public domain | The RFC imposes no public-DNS condition. Core checks host syntax offline. Each client must be able to reach and authenticate the configured authority. |
| Effective port | Discovery inherits the resource port. HTTPS defaults to 443 and HTTP preview defaults to 80. Explicit non-default ports in the valid TCP range are supported. |
| Canonical representation | Core lowercases the scheme and host for origin comparison and compares effective ports. Canonical origins omit default ports. JSON preserves the resource identifier exactly, including case, any explicit port, path and terminal slash. Clients compare the decoded string code point for code point, with no Unicode normalization. |

Core requires a trusted, explicitly configured origin. It rejects credentials,
ambiguous IPv4 spellings, trailing DNS dots, malformed hosts and ports, and
origins with paths, queries or fragments. The resource identifier permits
ASCII unreserved path segments and up to 2,048 bytes. Dot segments, empty
interior segments, nested `.well-known`, percent escapes, queries and fragments
are excluded from the library profile. Structural and origin binding checks
apply in all profiles.

| Publication mode | Strict | Development | Testing |
| --- | --- | --- | --- |
| Static, root resource | HTTPS | HTTPS or HTTP with warnings | HTTPS or HTTP with warnings |
| Dynamic, root or path resource | HTTPS | HTTPS or HTTP with warnings | HTTPS or HTTP with warnings |
| Symfony external | Delegated, valid origin syntax required | Delegated, valid origin syntax required | Delegated, valid origin syntax required |

## Requirements and supported publication

| Requirement | Coverage or limit |
| --- | --- |
| MUST serve the derived URI with GET, 200 and an `application/json` object (§§3–3.2). | Core shares validation and response bytes between both managed modes. HTTP also supports bodyless HEAD and responds 405 to unsupported methods. Static status, MIME and headers are web server settings. |
| MUST include `resource` and preserve exact identity (§§2, 3.3, 6). | Core requires the field, ensures it belongs to the configured origin, preserves its spelling and isolates exact tenant paths. Client verification is a separate operation. |
| MUST use arrays for multivalued parameters and omit parameters with zero values (§3.2). | Core validates list types and omits empty optional lists. The explicit empty `bearer_methods_supported` array retains its meaning under §2. |
| SHOULD advertise scopes and include a human-readable resource name (§2). | Both are optional. Core accepts a UTF-8 name and omits an empty scope list. Each `scopes_supported` item must be one [RFC 6749 §3.3 token](https://www.rfc-editor.org/rfc/rfc6749.html#section-3.3). Use `["openid", "books:read"]` for two scopes. Core preserves case and rejects spaces, double quotes, backslashes, controls and non-ASCII characters in every profile. |
| MAY advertise the other unsigned base fields (§2). | Core accepts the fields below and validates types, bearer methods and URL syntax. Core excludes `none` for resource signing and DPoP lists, and the registered HMAC algorithms for DPoP. Algorithm registration and configured capabilities require deployment validation. |
| MUST use HTTPS for `jwks_uri`. A linked set containing both signing and encryption keys MUST include `use` for every key (§2). | Core validates the URI in all profiles and excludes inline keys. Remote JWK Set validation belongs to the deployment. Advertised issuer identifiers also require HTTPS in all profiles. |
| MAY localize display metadata, sign metadata or use additional members or alternate registered suffixes (§§2–3). | Tagged fields, signed metadata, extension claims and alternate suffixes are outside this L2 profile. |
| MAY advertise authorization-server cross-links and use the WWW-Authenticate challenge mechanism (§§4–5). | Managing authorization server metadata and generating or consuming resource authentication challenges are outside this publisher. |
| MUST use TLS and check certificate and resource identity (§§3.3, 6, 7). | Core validates configured origins and exact output offline. The deployed service and discovery client handle TLS and live identity checks. |

The HTTP response is direct and sends `Cache-Control: no-store` and
`Access-Control-Allow-Origin: *` under the library policy. RFC 9728 specifies
no endpoint-specific CORS or caching headers. Core offers no redirect mode
for this suffix. Symfony external mode leaves the route and file unmanaged.

## Configuration

The CLI API template and starter schema include this endpoint disabled.
The active metadata schema is enforced by Core. Set the resource to its
actual identifier before enabling publication.

The example shows the flat Core and CLI configuration. Symfony puts metadata
under `fields` and selects `mode: static` or `mode: dynamic` next to `enabled`.

| Optional group | Fields |
| --- | --- |
| Issuers and keys | `authorization_servers`, `jwks_uri`. Core accepts HTTPS URLs with valid DNS or IP authorities. Issuer identifiers also follow the safe path policy. |
| Display metadata | `resource_name`, `resource_documentation`, `resource_policy_uri`, `resource_tos_uri`. Informational links allow HTTP or HTTPS. All link URLs exclude credentials and fragments under the library policy. |
| Capability lists | `scopes_supported`, `bearer_methods_supported`, `resource_signing_alg_values_supported`, `authorization_details_types_supported`, `dpop_signing_alg_values_supported`. |
| Boolean flags | `tls_client_certificate_bound_access_tokens`, `dpop_bound_access_tokens_required`. Omitted flags retain the RFC default of false. |

## Live deployment checks

Local preview checks configuration, tenant routing and response bytes. Test
real clients against the deployed URL, including exact resource comparison
and challenge-based discovery when offered. Check client reachability, DNS or
IP identity, the public port and path, proxy forwarding, TLS settings under
BCP 195, certificate chain and service identity under RFC 9525, and actual
HTTP status, MIME and headers. Verify the advertised authorization servers,
public JWK Set and per-key usage, scopes, signing, mTLS and DPoP behavior.
Audience restrictions and token enforcement belong to the OAuth components.
[RFC 9728 §7](https://www.rfc-editor.org/rfc/rfc9728.html#section-7)
[RFC 9449 §4.2](https://www.rfc-editor.org/rfc/rfc9449.html#section-4.2)

## Related standards

[`oauth-authorization-server`](oauth-authorization-server.md), [`openid-configuration`](openid-configuration.md).
