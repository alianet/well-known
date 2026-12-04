# Matrix client discovery

Point Matrix clients toward the client API and optionally an identity server. Use discovery when those services run at a different origin from the Matrix server name.

Path `/.well-known/matrix/client`. **Core level L2**. Static and dynamic publication is opt-in.

## Quick start

Keep the sample disabled in shared configuration. Replace its illustrative values before enabling a real deployment.

```json
{
  "endpoints": {
    "matrix/client": {
      "enabled": false,
      "mode": "static",
      "homeserver": "https://matrix.example.com:8448/client/",
      "identity_server": "https://identity.example.com"
    }
  }
}
```

Pass the document fields without `enabled` or `mode` as `$fields` in the PHP example. For static files, pass the whole configuration array to the [static publication API](../static-publishing.md).

```php
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Endpoint;

$standard = Standard::MatrixClient;
$origin = 'https://example.com';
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

Set `homeserver` to the client API base URL and optionally `identity_server` to the identity API base URL.

## Development and testing

Use `http://localhost:8085` with the `development` or `testing` profile for local preview. HTTP base URLs are also accepted with warnings in these profiles. Pass the same profile to each Core API in the workflow. See [publication profiles](../validation-profiles.md) for origin rules and diagnostics.

## Example document

Served as `application/json`.

```json
{"m.homeserver":{"base_url":"https://matrix.example.com:8448/client/"},"m.identity_server":{"base_url":"https://identity.example.com"}}
```

The renderer emits this body without a trailing newline.

## Specification and coverage

This L2 profile serves the Matrix Client-Server discovery document at
`/.well-known/matrix/client`. It supports static files and dynamic HTTP and
is disabled by default. The IANA registration is the permanent parent suffix
`matrix`. Reviewed on 2026-12-02 against stable Matrix v1.19, released
2026-07-08, and the unstable v1.20 changelog.
[IANA Well-Known URIs](https://www.iana.org/assignments/well-known-uris)
[Matrix v1.19 endpoint](https://spec.matrix.org/v1.19/client-server-api/#getwell-knownmatrixclient)
[Stable changelog](https://spec.matrix.org/v1.19/changelog/v1.19/)
[Unstable changelog](https://spec.matrix.org/unstable/changelog/unstable/)

## Publication origins

| Dimension | Discovery rule and Core policy |
| --- | --- |
| Scheme | Matrix clients construct an HTTPS URI. Core strict requires HTTPS. |
| Hostname type | Extract the hostname from the server name in the Matrix user ID. The grammar accepts DNS names, IPv4 and bracketed IPv6. Core checks ordinary HTTP hostname syntax, rejecting trailing dots, ambiguous numeric addresses and IPv6 zone IDs. |
| Public domain | The discovery host must be reachable and trusted by the intended clients. The discovery grammar does not impose a public suffix or publicly resolvable DNS name. Core accepts syntactically valid local DNS names and IP literals, including in strict mode. |
| Effective port | The initial discovery URI contains no port, so HTTPS uses 443 even when the Matrix server name contains an explicit custom port. Core treats absent HTTPS port and explicit 443 alike. Port 8448 has no special role here. Advertised base URLs have independent hosts and ports. |
| Canonical representation | The discovery URI is `https://<hostname>/.well-known/matrix/client`, with exactly this path spelling and no query or trailing slash. Core routes by lowercased scheme and host plus effective port. Its canonical origin omits the scheme's default port and retains brackets for IPv6. It preserves the exact configured base URL strings, including case, escapes, explicit ports and trailing slashes. Matrix server names in user IDs are case-sensitive. Core does not compare Matrix user IDs or use base URLs as tenant identifiers. |

[Well-known discovery algorithm](https://spec.matrix.org/v1.19/client-server-api/#well-known-uris)
[Matrix server name grammar](https://spec.matrix.org/v1.19/appendices/#server-name)

| Profile | Static and dynamic origin | Advertised base URLs |
| --- | --- | --- |
| `strict` | HTTPS, effective port 443 | HTTPS, any valid port |
| `development` | HTTP or HTTPS, any valid port. Nonstandard discovery transport produces an origin warning. | HTTP or HTTPS. HTTP produces a document warning. |
| `testing` | Same as development | Same as development |

All profiles reject malformed origins. Core restricts advertised URLs to
HTTP(S) URLs without user information, query, fragment, malformed escapes
or literal or percent-encoded ASCII controls. It preserves optional path
prefixes. The strict HTTPS rule for advertised URLs is a library policy
beyond Matrix's general transport recommendation. Preview acceptance
does not establish interoperability with live clients.

## Requirements

| Level | Requirement | Behavior or limit |
| --- | --- | --- |
| Required | Unauthenticated GET at the exact discovery path returns a JSON object with `m.homeserver.base_url`. No request parameters or body are defined. | Core serves 200 and `application/json`. Query values do not affect the response. Unconfigured paths fall through so the host can return 404. |
| Optional | `m.identity_server` may be omitted. When present it requires `base_url`. | Both publishers share validation and rendering. |
| MAY / MUST | Additional application keys are optional and must follow Java package namespacing. | The supported field set is limited to the two standard entries. Extra fields are rejected. |
| SHOULD / MUST | Offer browser CORS headers. Matrix browser-facing endpoints support OPTIONS without executing endpoint logic. | Dynamic publication provides wildcard origin, route methods and the Matrix request header list. OPTIONS returns empty 204. Generated Apache and Nginx snippets apply the same route-specific policy. |
| Library policy | HEAD, method errors, caching and redirects. | HEAD returns GET headers without a body. Unsupported methods receive 405 and Allow. GET and HEAD use a 300-second cache by default. Generated snippets apply the same cache lifetime. Core serves directly. Redirect publication is unsupported. Unstable v1.20 additionally recommends client following of 30x with loop prevention and normal X.509 validation, and CORS on each redirect hop. |
| SHOULD | Clients probe the advertised homeserver at `/_matrix/client/versions` and validate the response. Identity service discovery uses `/_matrix/identity/v2`. | Live probes, redirects, client behavior, browser CORS enforcement, network reachability, DNS, TLS trust and deployment routing are outside local validation and preview. |

Symfony external mode leaves the route and file entirely to the operator.
For static hosting, serve the exact extensionless file as
`application/json`, add `Access-Control-Allow-Origin: *` and configure
OPTIONS with the supported methods and Matrix request headers. CLI server
snippets set the MIME type, cache and CORS headers and handle OPTIONS. Configure those policies on other static hosts.

## Configuration

The CLI full template and its disabled-template schema include
`matrix/client` automatically.

Symfony uses `fields.homeserver` and optional `fields.identity_server` in
static mode. The existing dynamic configuration uses `homeserver` and
`identity_server` directly under the endpoint settings. Core accepts the
same document fields through `Standard::MatrixClient` and retains the
`Endpoint::matrixClient()` factory.

## Related standards

[`matrix/server`](matrix-server.md).
