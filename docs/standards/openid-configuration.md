# OpenID Connect provider configuration

Advertise OpenID Connect provider metadata for an issuer. Relying parties use discovery to find endpoints and public key information.

Path `/.well-known/openid-configuration`. **Core level L2**. Static and dynamic publication is opt-in.

## Quick start

Keep the sample disabled in shared configuration. Replace its illustrative values before enabling a real deployment.

```json
{
  "endpoints": {
    "openid-configuration": {
      "enabled": false,
      "mode": "static",
      "issuer": "https://auth.example.com",
      "authorization_endpoint": "https://auth.example.com/authorize",
      "token_endpoint": "https://auth.example.com/token",
      "jwks_uri": "https://auth.example.com/keys",
      "response_types_supported": [
        "code"
      ],
      "grant_types_supported": [
        "authorization_code"
      ],
      "subject_types_supported": [
        "public"
      ],
      "id_token_signing_alg_values_supported": [
        "RS256"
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

$standard = Standard::OpenId;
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

Set `issuer`, `jwks_uri`, `response_types_supported`, `subject_types_supported` and `id_token_signing_alg_values_supported`. Consult the metadata matrix below for authorization, token endpoint and optional fields.

## Development and testing

Use `http://localhost:8085` with the `development` or `testing` profile for local preview. Set `issuer` to `http://localhost:8085` and keep the advertised service URLs HTTPS. Pass the same profile to each Core API in the workflow. See [publication profiles](../validation-profiles.md) for origin rules and diagnostics.

## Example document

Served as `application/json`.

```json
{"issuer":"https://auth.example.com","authorization_endpoint":"https://auth.example.com/authorize","token_endpoint":"https://auth.example.com/token","jwks_uri":"https://auth.example.com/keys","response_types_supported":["code"],"subject_types_supported":["public"],"id_token_signing_alg_values_supported":["RS256"],"grant_types_supported":["authorization_code"]}
```

## Specification and coverage

OpenID Connect Discovery 1.0 incorporating errata set 2 is the OpenID
Foundation Final specification dated December 15, 2023. IANA lists
`openid-configuration` as permanent. This library publishes the documented
L2 provider metadata profile, disabled by default.
[OpenID Connect Discovery §§2–5, 7–8](https://openid.net/specs/openid-connect-discovery-1_0-errata2.html),
[IANA Well-Known URIs](https://www.iana.org/assignments/well-known-uris/well-known-uris.xhtml),
[RFC 3986 §3.2](https://www.rfc-editor.org/rfc/rfc3986.html#section-3.2).

## Publication origins

| Dimension | Discovery URI and Core policy |
| --- | --- |
| Scheme | Discovery uses the HTTPS issuer scheme. Strict enforces HTTPS. Development and testing accept HTTP origins and HTTP issuer identifiers with warnings. |
| Hostname type | Discovery uses the issuer host. Core accepts syntactically valid ASCII DNS names (including localhost and Docker service names), dotted-decimal IPv4 and bracketed IPv6. |
| Public domain | The specification does not impose a public DNS suffix or DNS ownership check. Core applies no such filter. Actual clients need a reachable host and a certificate that verifies the issuer's DNS or IP identity. |
| Effective port | Discovery uses the issuer port, defaulting to 443 for HTTPS. HTTP preview defaults to 80. Core accepts explicit ports 1–65535 and binds publication by effective port. |
| Canonical representation | The Core routing origin lowercases scheme and host, omits the default port when serialized canonically, and normalizes IPv6 addresses for comparison. The metadata preserves the complete issuer string, including case, any explicit default port, and trailing slash. Equivalent routing origins do not imply equal issuer identifiers. |

Construct the discovery URI by removing a trailing slash from the issuer
and appending `/.well-known/openid-configuration`. For example,
`https://auth.example.com:8443/Tenant/` uses
`https://auth.example.com:8443/Tenant/.well-known/openid-configuration`.
The metadata still contains `https://auth.example.com:8443/Tenant/`.
The route takes no discovery parameters. There is no library redirect mode.

| Mode | Strict | Development and testing |
| --- | --- | --- |
| Static | Direct root-issuer file over HTTPS | Same root path and file bytes. HTTP origin and issuer allowed with warnings. |
| Dynamic | Direct HTTPS route for root and path-based issuers | Same route rules. HTTP origin and issuer allowed with warnings. |
| Symfony external | Delegated to the operator | Delegated to the operator. All profiles check origin syntax and omit managed files and routes. |

Origin binding requires the scheme, host and effective port to agree with the
configured issuer in every managed mode and profile. Core restricts origins
to HTTP(S) authorities without user information, paths, query or fragment,
and rejects ambiguous numeric hosts, trailing DNS dots and leading zeroes in
ports. Core restricts issuer paths to ASCII unreserved segments, with no dot
segments, interior empty segments, percent escapes or nested `.well-known`.
Issuer identifiers are capped at 2,048 bytes. These restrictions keep
publication paths unambiguous. Static generation supports root issuers,
including a root issuer spelled with a trailing slash.

## Requirements and supported metadata

| Level | Requirement | Local behavior |
| --- | --- | --- |
| MUST, §§3, 4–4.2 | Publish a JSON metadata object at the issuer-derived URI. Serve it by GET with status 200 and `application/json`. | Static and dynamic share a renderer. Dynamic also supports HEAD and returns 405 with `Allow: GET, HEAD` for other methods. Static hosting must configure the MIME type for the extensionless file. |
| MUST, §§4.3, 5 | The discovery issuer, metadata `issuer` and token `iss` compare exactly after JSON unescaping, without Unicode normalization. | Core preserves the issuer verbatim and binds its origin and exact path. Relying parties perform the actual identifier comparison. |
| MUST, §3 | Include `issuer`, `authorization_endpoint`, `jwks_uri`, `response_types_supported`, `subject_types_supported` and `id_token_signing_alg_values_supported`. Include `token_endpoint` unless only the Implicit Flow is used. | Core requires the fields, accepts `public` and `pairwise` subject types and requires `RS256`. Omit the token endpoint only with explicit `implicit` grants and implicit OpenID response types. |
| MUST and SHOULD, §3 | Authorization, token, UserInfo, JWKS and registration URLs use HTTPS. UserInfo and registration are recommended. The linked JWK Set excludes private and symmetric keys. | HTTPS service URLs can use local DNS, IP literals, custom ports and queries. Core rejects credentials and fragments in service URLs and rejects inline keys as unsupported metadata. It never fetches the referenced JWK Set. |
| SHOULD advertise scopes (§3) | Providers must support `openid` and may omit supported scopes from discovery. | Each `scopes_supported` item must be one [RFC 6749 §3.3 token](https://www.rfc-editor.org/rfc/rfc6749.html#section-3.3). Use `["openid", "books:read"]` for two scopes. Core preserves case and rejects spaces, double quotes, backslashes, controls and non-ASCII characters in every profile. Multi-part response types such as `code id_token` remain valid. |
| SHOULD and MAY, §§3, 4.2 | Additional metadata describes the provider's capabilities. Empty arrays are omitted. | Supports string lists for scopes, grants, claims, token authentication methods and signing algorithms, and the PKCE extension `code_challenge_methods_supported`. Empty optional lists are omitted. HTTPS or HTTP is allowed for informational `service_documentation`. |
| MUST and SHOULD, §3 | Client authentication signing algorithms exclude `none`. Servers should support RS256 for JWT client authentication. Use of an unsigned ID Token is restricted by the actual response flow. | Core rejects `none` for client authentication. Runtime token issuance and checks against advertised capabilities are provider responsibilities. |
| SHOULD, §4 | Support browser clients via CORS or an equivalent mechanism. | Dynamic publication returns wildcard CORS and `Cache-Control: no-store`. Static hosting controls both headers. |
| MUST, §§7.1–7.2 | Use TLS with confidentiality and integrity and verify the server certificate. | Local validation checks URI syntax and scheme. TLS negotiation, trust chain, certificate identity, and proxy behavior require deployment verification. |

This profile covers the listed fields. Other optional metadata, including
request objects, encryption, locale and policy metadata, is outside the
authoring profile. Provider conformance, including which flows, scopes and
response types it actually supports, requires live checks. A library
`dynamic` route only serves metadata. Dynamic client registration is an
independent protocol capability.

## Configuration example

Replace sample URLs with those of the provider before enabling publication.
The Core and CLI static schema uses the endpoint entry in the [quick start](#quick-start). Symfony uses the
same metadata inside the endpoint's `fields` map and sets its publication
`mode` separately. The CLI API starter already lists the endpoint with
`enabled: false`.

Local preview verifies the generated bytes, lookup path and configured origin
binding. For production, verify client reachability, trusted proxy origin
handling, web server MIME/CORS/cache behavior, TLS and certificate identity,
the exact issuer across metadata, WebFinger when used, and ID Tokens, and the
availability and behavior of advertised endpoints and public keys.
[Discovery security considerations](https://openid.net/specs/openid-connect-discovery-1_0.html#Security),
[HTTP certificate verification](https://www.rfc-editor.org/rfc/rfc9110.html#section-4.3.4),
[RFC 9525 service identity](https://www.rfc-editor.org/rfc/rfc9525.html).

## Related standards

[`oauth-authorization-server`](oauth-authorization-server.md), [`oauth-protected-resource`](oauth-protected-resource.md).
