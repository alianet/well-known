# WebFinger

Resolve a public resource URI to a JSON Resource Descriptor. A tenant-specific provider can expose account or service links with optional relation filtering.

Path `/.well-known/webfinger`. **Core level L3**. Dynamic publication is opt-in.

Supply a tenant-scoped `WebFingerProvider` that returns public `WebFingerRecord` objects. Records contain a subject URI and links with `rel`, optional `href` and optional `type`. A request for `acct:alice@example.com` can return the example below.

## Development and testing

Use `http://localhost:8085` with the `development` or `testing` profile for local preview. Pass the same profile to each Core API in the workflow. See [publication profiles](../validation-profiles.md) for origin rules and diagnostics.

## Example HTTP response

```http
HTTP/1.1 200 OK
Content-Type: application/jrd+json
Cache-Control: no-store
Access-Control-Allow-Origin: *

{"subject":"acct:alice@example.com","links":[{"rel":"https://webfinger.net/rel/profile-page","href":"https://example.com/alice"}]}
```

## Specification and coverage

WebFinger is a permanent IETF registration in the [IANA Well-Known URI registry](https://www.iana.org/assignments/well-known-uris/).
The governing specification is [RFC 7033](https://www.rfc-editor.org/info/rfc7033/),
IETF Proposed Standard, September 2013. The RFC Editor lists no updates or
[errata for RFC 7033](https://errata.rfc-editor.org/search/?rfc_number=7033)
as checked on 2026-12-02. [RFC 7565](https://www.rfc-editor.org/rfc/rfc7565.html)
defines the `acct` URI scheme separately. [RFC 8288 §2.1.1](https://www.rfc-editor.org/rfc/rfc8288.html#section-2.1.1)
supersedes RFC 5988 for registered link relations. RFC 7033 §4.4.4.1
specifies its own comparison for URI relations.

Core provides **L3 dynamic publication** of public JSON Resource Descriptors
(JRDs), disabled by default. A static file cannot perform the resource
lookup, select links, or distinguish malformed from unknown resources. The
static planner has no WebFinger entry, so static and dynamic byte parity
does not apply. Managed redirects are outside this profile. Symfony's
generic `external` setting leaves publication to the operator.

## Publication origins

The initial discovery URI is
`https://<authority>/.well-known/webfinger?resource=<encoded-uri>`
with optional repeated `rel` parameters. The client normally chooses the
resource URI's host when present. Out-of-band instructions or an application
profile can select another authority. The server uses its configured origin
to select a tenant. It passes the decoded identifier to that tenant's provider
without rewriting it or imposing a resource-host match.
[RFC 7033 §§4–4.2, 8.2 and 9.1](https://www.rfc-editor.org/rfc/rfc7033.html#section-4)

| Origin dimension | Core policy |
| --- | --- |
| Scheme | HTTPS in `strict`. Explicit `development` and `testing` allow HTTP with an origin-policy warning. HTTP previews fall outside RFC 7033's transport requirements. |
| Hostname type | Core accepts ASCII DNS names (including localhost, single-label service names and private DNS), IPv4 and bracketed IPv6 in all profiles. |
| Public domain | RFC 7033 does not require public DNS registration. The client must be able to reach the selected host and validate its TLS certificate. Core performs neither check. |
| Effective port | HTTPS defaults to 443. A client with the correct authority can use an explicit valid port. Core accepts ports 1–65535 and keeps nondefault ports distinct. HTTP previews default to 80. |
| Canonical representation | `Origin::canonical()` lowercases the scheme and host, omits the scheme's default port, and preserves brackets on IPv6. Routing keys include the effective port, so explicit default ports match omitted ports and collide at configuration time. Resource, subject, href and URI relation strings retain their original spelling. |

[RFC 9110 §§4.2.2–4.3.1](https://www.rfc-editor.org/rfc/rfc9110.html#section-4.2.2)
defines the HTTPS default port and origin comparison. Core uses its shared
[origin syntax policy](../validation-profiles.md) in all profiles, including
the stricter requirement for a bare origin with an unambiguous ASCII host
and a valid port. Paths, userinfo, queries and fragments are rejected in
publication origins.

## Requirements and coverage

| Requirement | Level | Core behavior |
| --- | --- | --- |
| Query the exact well-known path with HTTPS GET and one `resource` URI (§§4–4.2, 9.1) | MUST | Exact origin and path. One percent-decoding pass, with literal plus signs preserved. Missing, duplicate or structurally invalid resource values return 400 before lookup. Unknown resources return 404. |
| Encode query values per URI query syntax, escaping embedded ampersands and equals signs (§4.1) | MUST for clients | Encoded delimiters reach the provider unchanged after decoding. Raw ampersands delimit parameters and literal equals signs in parameter values are rejected. Parsing is bounded to 4096 bytes and 32 parameters, with basic ASCII URI syntax checks and no scheme-specific identifier validation. |
| Return JRD by default and ignore unsupported requested representations (§4.2) | MUST | GET returns 200 with UTF-8 JSON and `application/jrd+json`; JRD is the only supported representation. |
| Allow repeated `rel` filters (§4.3) | SHOULD support | Keeps matching links in provider order, with an empty list when nothing matches. Subject is preserved. Registered relation tokens match case-insensitively. URI relations use simple string comparison (§4.4.4.1). |
| Include a subject and allow its value to differ from the requested resource (§4.4.1) | SHOULD include, MAY differ | The public record always has a subject chosen by the provider. The provider owns lookup and any resource equivalence. |
| Give each link exactly one URI or registered relation identifier (§4.4.4.1) | MUST | Each link requires one syntactically valid relation. Registration and application semantics are the provider's responsibility. The supported optional link fields are `href` and `type`. Aliases, titles and property maps are outside this JRD profile. |
| Send `Access-Control-Allow-Origin` (§5) | MUST | Matched responses include the recommended wildcard for public records. Credentialed or restricted CORS is outside this profile. |
| Redirect only to HTTPS when redirecting, and validate certificates again (§§4.2, 7) | MAY redirect, MUST use HTTPS if redirecting | Managed hosted redirects and client redirect handling are outside this profile. |
| Supply cache validators or expiration information (§4.2) | MAY | Core sends `Cache-Control: no-store`. HEAD is a library extension with GET headers and an empty body. Unsupported methods receive 405 with `Allow: GET, HEAD`. |

## Configuration

Construct `Endpoint::webFinger($provider)` explicitly and bind it to a
configured origin in `EndpointResolver`. For a preview, pass
`ValidationProfile::Development` or `ValidationProfile::Testing` to the
factory.

```php
use Alianet\WellKnown\Http\Endpoint;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResolver;

$origin = 'https://accounts.example.com';
$resolver = new EndpointResolver([$origin => [Endpoint::webFinger($provider)]]);
$result = $resolver->resolve(new EndpointContext(
    $origin,
    'GET',
    '/.well-known/webfinger',
    'resource=acct%3Aalice%40example.com',
));
```

A Symfony configuration can keep the endpoint disabled until the
application supplies a tenant-specific service implementing
`WebFingerProvider`.

```yaml
well_known:
    origin: 'https://accounts.example.com'
    endpoints:
        webfinger:
            enabled: false
            mode: dynamic
            provider: app.accounts.webfinger
```

The standalone CLI document schema and template cover static publication.
WebFinger belongs in the Symfony endpoint configuration or a custom HTTP
adapter using Core. Keep provider records public and bounded. Core returns
the provider's descriptors without fetching or opening their URLs.

## Live verification

Local tests exercise routing, query parsing, provider boundaries and response
headers. A live client must derive or receive the right authority, reach it,
validate the hostname or IP and the certificate chain, and avoid HTTP
fallback on HTTPS failure. Hosted redirects require separate HTTPS and
certificate checks at each destination. Verify the public DNS or IP,
effective port, proxy forwarding and tenant isolation on the deployed
service. Verify the deployed MIME type, cache policy and browser CORS, and
test with the intended application client. TLS trust, reachability, remote
link behavior and application-specific semantics are outside local preview.

## Related standards

[`matrix/server`](matrix-server.md), [`nodeinfo`](nodeinfo.md).
