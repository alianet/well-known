# OAuth authorization server metadata

Advertise OAuth authorization server metadata. Clients use it to discover service URLs and choose supported authorization and authentication options.

Path `/.well-known/oauth-authorization-server`. **Core level L2**. Static and dynamic publication is opt-in.

## Quick start

Keep the sample disabled in shared configuration. Replace its illustrative values before enabling a real deployment.

```json
{
  "endpoints": {
    "oauth-authorization-server": {
      "enabled": false,
      "mode": "static",
      "issuer": "https://auth.example.com",
      "authorization_endpoint": "https://auth.example.com/authorize",
      "token_endpoint": "https://auth.example.com/token",
      "response_types_supported": [
        "code"
      ],
      "grant_types_supported": [
        "authorization_code"
      ],
      "code_challenge_methods_supported": [
        "S256"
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

$standard = Standard::OAuthServer;
$origin = 'https://auth.example.com';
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

Set `issuer` and `response_types_supported`. Consult the metadata matrix below for conditional service URLs and supported grants, scopes, client authentication and PKCE fields.

## Development and testing

Use `http://localhost:8085` with the `development` or `testing` profile for local preview. Set `issuer` to `http://localhost:8085` and keep the advertised service URLs HTTPS. Pass the same profile to each Core API in the workflow. See [publication profiles](../validation-profiles.md) for origin rules and diagnostics.

## Example document

Served as `application/json`.

```json
{"issuer":"https://auth.example.com","authorization_endpoint":"https://auth.example.com/authorize","token_endpoint":"https://auth.example.com/token","response_types_supported":["code"],"grant_types_supported":["authorization_code"],"code_challenge_methods_supported":["S256"]}
```

## Specification and coverage

Core provides an opt-in **L2** publisher for unsigned OAuth authorization server
metadata. The suffix is permanently registered with IANA. The governing
specification is RFC 8414, Proposed Standard, June 2018. The 2026-12-02 review
found no published RFC updating RFC 8414 and no verified errata. Reports
7793 and 9178 concern required response types and example issuers. The published
requirements for both still apply. Editorial report 8696 was rejected.
[IANA registry](https://www.iana.org/assignments/well-known-uris)
[RFC 8414](https://www.rfc-editor.org/info/rfc8414/)
[Errata](https://errata.rfc-editor.org/search/?rfc_number=8414)

## Publication origins

For issuer `https://auth.example.com:8443/Tenant/`, discovery queries
`https://auth.example.com:8443/.well-known/oauth-authorization-server/Tenant`.
The suffix goes before the issuer path. The path's terminal slash is removed
when constructing the discovery URI. An issuer with an empty path or just
`/` uses the bare well-known path. Discovery takes no query parameters.
[RFC 8414 §§2–4](https://www.rfc-editor.org/rfc/rfc8414.html#section-2)

| Property | RFC and Core behavior |
| --- | --- |
| Scheme | HTTPS is mandatory for issuer and discovery. Strict enforces it. Development and testing accept HTTP with origin and issuer warnings. |
| Host type | Discovery inherits the issuer host. Core accepts ASCII DNS names, including local names, IPv4, and bracketed IPv6 in all profiles. |
| Public domain | RFC 8414 imposes no public-DNS condition. Core checks host syntax offline. The issuer host still has to be reachable and authenticated by its clients. |
| Effective port | Discovery inherits the issuer port. HTTPS defaults to 443. HTTP preview defaults to 80. Core accepts explicit non-default ports in the valid TCP range. |
| Canonical representation | Core lowercases the scheme and host for routing and compares effective ports. Its canonical origin serialization omits default ports. The JSON issuer keeps its original case, port spelling, path and terminal slash. Clients compare that issuer with the issuer they started with, code point for code point, with no Unicode normalization. |

Core restricts issuer paths to ASCII unreserved segments and a maximum
identifier length of 2,048 bytes. It rejects dot segments, empty interior
segments, nested `.well-known`, percent escapes, user info, queries and
fragments. Origin syntax also rejects ambiguous IPv4 spellings, trailing
DNS dots and malformed port or host representations. These checks apply
in every profile. Publishers configure the trusted origin explicitly.

## Requirements and supported publication

| Requirement | Coverage or limit |
| --- | --- |
| MUST publish a JSON object at the derived HTTPS URI and answer GET with 200 and `application/json` (§§3–3.2). | Static generation supports root issuers. The HTTP resolver supports root and path-based issuers. Both use the same validated body. HTTP also serves bodyless HEAD and rejects unsupported methods with 405. Configure static MIME and status behavior in the server. |
| MUST include `issuer` and `response_types_supported` (§2). MUST omit zero-element claims on the wire (§3.2). | Required fields are checked. List inputs must be nonempty and contain strings. Omit unneeded optional lists. The pending erratum on servers with zero response types remains outside this profile. |
| MUST include `authorization_endpoint` if a supported grant uses it and `token_endpoint` unless the grant set is implicit-only (§2). | Absent grant metadata uses the RFC default for requiredness. Core permits omitting authorization for explicit token-only grant sets it recognizes. Unknown grants conservatively require both endpoints. An implicit-only set may omit the token endpoint. |
| MAY advertise the remaining unsigned base claims (§2). | Core accepts the fields below. It checks container type and safe URL syntax. It leaves registered value semantics, BCP 47 tag validity, and actual endpoint capabilities to the operator. RFC defaults are left implicit. |
| MUST advertise signing algorithms with JWT authentication and MUST exclude `none`; token JWT authentication SHOULD support RS256 (§2). | Core checks the dependency and excludes `none` for the token, revocation and introspection lists. Actual signing support and the RS256 recommendation are deployment checks. |
| SHOULD advertise scopes, with some scopes optionally omitted (§2). | Core requires a nonempty list when present. Each `scopes_supported` item must be one [RFC 6749 §3.3 token](https://www.rfc-editor.org/rfc/rfc6749.html#section-3.3). Use `["openid", "books:read"]` for two scopes. Core preserves case and rejects spaces, double quotes, backslashes, controls and non-ASCII characters in every profile. A response type such as `code token` can still contain a space. Scope selection belongs to the authorization server. |
| MUST use HTTPS for `jwks_uri`. A linked JWK Set containing signing and encryption keys MUST include per-key `use` (§2). | Core validates the URI offline. It does not retrieve the JWK Set or check remote keys. Inline key material is outside the allowlist. |
| MAY publish signed metadata and extensions (§§2–2.1, 3.2). | Signed metadata, signing and verification, additional registered claims and alternate suffixes are outside this L2 profile. |
| MUST check exact issuer identity and TLS (§§3.3, 4, 6). | Core preserves issuer spelling and isolates configured origins and exact tenant paths. Certificate validation and comparing a retrieved issuer against the client's expected value belong to the client. |

The initial response is direct. Core supports no redirect mode for this
suffix. RFC 8414 sets no endpoint-specific cache or CORS header requirement.
The existing HTTP policy sends `Cache-Control: no-store` and
`Access-Control-Allow-Origin: *`. Static hosting supplies its own headers.
Symfony external mode delegates publication to the operator and installs
no route or file.

## Configuration

The CLI API profile template and its starter schema include the disabled
endpoint. Core validates active metadata fields at render time. Enable
publication only after substituting the actual authorization server URLs.

The example shows the flat Core and CLI configuration. Symfony puts the
metadata values under `fields` and selects `mode: static` or `mode: dynamic`
next to `enabled`.

| Optional field group | Supported fields |
| --- | --- |
| Endpoint and key URLs | `registration_endpoint`, `jwks_uri`, `revocation_endpoint`, `introspection_endpoint`. The library also requires HTTPS for configured authorization and token URLs in all profiles. |
| Informational URLs | `service_documentation`, `op_policy_uri`, `op_tos_uri`. HTTP and HTTPS are accepted. URL credentials and fragments are rejected for all URL fields. |
| Capability lists | `scopes_supported`, `response_modes_supported`, `grant_types_supported`, `ui_locales_supported`, `code_challenge_methods_supported`. |
| Authentication lists | `token_endpoint_auth_methods_supported`, `token_endpoint_auth_signing_alg_values_supported` and the corresponding `revocation_endpoint_*` and `introspection_endpoint_*` fields. |

## Live deployment checks

Local preview checks configuration, URI binding, route isolation and response
bytes. Verify client-side issuer comparison and actual client interoperability
against the deployed URL. Verify DNS or IP reachability from the client,
trusted proxy forwarding, the public port and path, TLS 1.2 support and
certificate name, chain and trust, and the final HTTP status, MIME and headers.
Check that authorization, token, registration, revocation and introspection
endpoints behave as advertised and that linked documentation and public keys
are correct. RFC 9700 supplies OAuth deployment security guidance, including
PKCE and grant selection. RFC 10070 updates JWT client authentication and
assertion grant specifications, where exact issuer identity can matter for
audience validation. Those operations run in the actual OAuth components.
[RFC 8414 §6](https://www.rfc-editor.org/rfc/rfc8414.html#section-6)
[RFC 9700](https://www.rfc-editor.org/info/rfc9700/)
[RFC 10070](https://www.rfc-editor.org/info/rfc10070/)

## Related standards

[`oauth-protected-resource`](oauth-protected-resource.md), [`openid-configuration`](openid-configuration.md).
