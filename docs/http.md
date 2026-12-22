# HTTP discovery

Create an endpoint resolver with a list of enabled endpoints for each trusted
origin. An empty resolver claims no routes. Select the origin from the
deployment's tenant mapping. Treat incoming Host and forwarding headers as
untrusted input when selecting that mapping.

```php
use Alianet\WellKnown\Http\Endpoint;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResolver;
use Alianet\WellKnown\Http\Route;

$resolver = new EndpointResolver([
    'https://example.com' => [
        Endpoint::redirect(Route::ChangePassword, '/account/password'),
        Endpoint::matrixClient('https://matrix.example.com'),
    ],
]);

$result = $resolver->resolve(new EndpointContext(
    'https://example.com',
    'GET',
    '/.well-known/matrix/client',
));
```

Pass the original case-sensitive HTTP method, the raw path without its query
string, and the raw query string without the leading question mark as the
fourth argument. Keep encoded path bytes intact at the adapter boundary. The
resolver compares exact paths and recognizes the two allowed segments in the
Matrix namespace. Duplicate routes for an origin are configuration errors.

A null result means the adapter should continue routing or issue its own 404.
A returned result carries a status code, headers as name-to-list mappings,
and body bytes. An enabled route rejects unsupported methods with 405 and
`Allow`. HEAD uses the GET status and headers with an empty body. ACME and
other external routes remain available to the surrounding server.

Use `Endpoint::webFinger($provider)` with a `WebFingerProvider` that looks up
public records within its assigned tenant. Use independently scoped providers
for different tenants. A provider receives one decoded URI and returns
`WebFingerRecord` or null. URI lookup and data-source availability are the
provider's responsibility. The core parses at most 32 parameters and 4096
query bytes, preserves literal plus signs and repeated `rel` values, and
ignores unknown parameters. Invalid queries yield 400. A valid query without
a public record yields 404. Relation filtering preserves record order. See the [WebFinger publication profile](standards/webfinger.md).

See [publication origin and validation profiles](validation-profiles.md) for
origin syntax and development publication policy.
Redirect targets are trusted deployment settings and may be explicit HTTPS
URLs or root-relative paths. Query parameters on requests never modify the
configured target. Configure TLS and ensure the advertised destinations
actually provide the corresponding services.

## Requirements and supported profiles

| Profile and primary source | Requirements and implementation | Scope limits |
| --- | --- | --- |
| HTTP routing, [RFC 9110, June 2022, §§9.3.2 and 15.5.6](https://www.rfc-editor.org/rfc/rfc9110.html#section-9.3.2) | HEAD has no content. A 405 MUST include Allow. Tests cover both and distinguish route misses from WebFinger 404. | The adapter handles request parsing, server-wide method recognition, and response emission. |
| [Change password](standards/change-password.md), [W3C Working Draft §3](https://www.w3.org/TR/change-password-url/#semantics) | L3 redirect. The exact path serves 302 for GET and HEAD with the configured Location and no-store. Strict requires HTTPS. Development and testing also accept HTTP. | Discovery redirect only. Browser trust, client navigation and the destination password change flow are outside the profile. |
| [CalDAV](standards/caldav.md), [RFC 6764 §5](https://www.rfc-editor.org/rfc/rfc6764.html#section-5) | L3 redirect. The exact path serves 307 and no-cache for GET, HEAD, OPTIONS and PROPFIND. Strict requires HTTPS. Development and testing also accept HTTP. All profiles allow valid DNS or IP origins on custom ports. | Public discovery only. DNS, other methods, authentication and the calendar service are outside the profile. |
| [CardDAV](standards/carddav.md), [RFC 6764 §5](https://www.rfc-editor.org/rfc/rfc6764.html#section-5) | L3 redirect. The exact path serves 307 and no-cache for GET, HEAD, OPTIONS and PROPFIND. Strict requires HTTPS. Development and testing also accept HTTP. All profiles allow valid DNS or IP origins on custom ports. | Public discovery only. DNS, other methods, authentication and the address book service are outside the profile. |
| WebFinger, [RFC 7033, September 2013, §§4–6](standards/webfinger.md) | HTTPS GET with a required resource URI. Optional repeated rel values filter links. Success uses 200 and application/jrd+json. The required CORS origin header uses the recommended wildcard on all matched responses. The HEAD extension sends the GET headers. Responses use no-store. | Public subject and links with rel, href and type. URI checks are syntactic and do not resolve or dereference resources. Aliases, properties, titles, authentication and hosted redirects are outside the profile. |
| [Matrix client discovery](standards/matrix-client.md) | HTTPS GET returns 200 with the homeserver and optional identity server base URLs. OPTIONS returns 204 with CORS headers. GET and HEAD use a 300-second cache. | Static and dynamic publication share the L2 document profile. Live checks of advertised services remain with clients and operators. |
| [NIP-05](standards/nostr.json.md) | GET serves the complete JSON mapping with wildcard CORS and no-store. HEAD sends the same headers. | L2 static and dynamic publication. The query leaves the body unchanged. Discovery redirects are prohibited. |
| [NodeInfo](standards/nodeinfo.md) | GET serves the discovery JRD as application/json. HEAD returns the same headers and no body. Responses use no-store and no CORS headers. | Static and dynamic rendering share the L2 profile. Schema payloads and client discovery are supplied externally. |
| [Matrix server discovery](standards/matrix-server.md) | HTTPS GET returns 200 with `m.server` and the recommended application/json type. The profile uses a 24-hour explicit cache lifetime and adds HEAD. It sends no CORS headers. | DNS names and IP literals with optional port. Federation, DNS resolution, certificates and fallback discovery are client or deployment responsibilities. |
| [Apple Associated Domains](standards/apple-app-site-association.md) | Exact HTTPS well-known path. GET and HEAD return 200 with application/json, no-store and no CORS or redirect. | L2 document serving. TLS, CDN access and app entitlements are deployment responsibilities. |
| [Digital Asset Links](standards/assetlinks.json.md) | Exact well-known path. GET and HEAD return 200 with application/json and no-store. | L2 direct statements. Strict publication requires HTTPS. App and host verification are deployment responsibilities. |
| [security.txt](standards/security.txt.md) | Exact path. GET and HEAD return 200 with `text/plain; charset=utf-8` and `Cache-Control: no-store`. | L2 unsigned publication. Strict requires HTTPS. Canonical binds to the configured URI spelling. |
| [MTA-STS](standards/mta-sts.txt.md) | Exact path on the policy origin. GET and HEAD return 200 with `text/plain; charset=us-ascii` and `Cache-Control: no-store`. | L2 policy publication. Strict requires HTTPS on effective port 443 at the policy host. DNS discovery and SMTP enforcement are external. |
| [GPC support resource](standards/gpc.json.md) | Exact path. GET and HEAD return 200 with application/json and no-store. | L2 support declaration. Strict publication requires HTTPS. Signal handling and deployed client verification are outside the profile. |
| [HTTP opportunistic encryption](standards/http-opportunistic.md) | Exact path. GET and HEAD return 200 with application/json and `public, max-age=300`. | Historic. Requires the logical HTTP origin in the list and an authenticated alternative service. |

The redirect routes publish only HTTP responses. The Matrix documents are
buffered at resolver configuration time and exposed through the HTTP API.
See [static publishing](static-publishing.md) for the existing document
profiles.

## Application services

Implement `Alianet\WellKnown\Http\ServiceProvider` in the application. Its
`definition()` returns a stable `ServiceDefinition`. Its
`handle(EndpointContext $request, array $parameters): EndpointResult` receives
named decoded strings and a byte string in `$request->body`. Adapters should
supply lowercase request header names with lists of string values.

This example illustrates a test path and policy only. It implements no EST operation.

```php
use Alianet\WellKnown\Http\PathParameter;
use Alianet\WellKnown\Http\ServiceDefinition;
use Alianet\WellKnown\Http\ServicePath;

return new ServiceDefinition(
    new ServicePath('est', ['test', new PathParameter('id', '[a-z]{1,32}')]),
    ['GET', 'HEAD', 'POST'],
    [200, 202],
    ['Content-Type'],
    maxBodyBytes: 4096,
);
```

Construct `new ServiceResolver(['https://example.com' => [$provider]])` and
call `resolve($context)`. An unmatched request returns null. A second argument
may be a closure taking a maximum byte count and returning up to that many bytes
from the request stream. It replaces the context body. Enforce transport limits
before buffering. The default body limit is zero. Strict mode enforces HTTPS
unless the resource explicitly opts out. Development and testing relax transport
only.

Use trusted PCRE fragments without delimiters, escaping the tilde delimiter.
Core matches the full parameter after one decode, allowing 1–255 ASCII letters,
digits, dots, underscores, tildes and hyphens, excluding a single dot and any
double dot. Do not decode again. Return binary strings unchanged, with an explicit
permitted Content-Type. Header names are matched case-insensitively. The provider
owns authorization and standard-specific validation of input and output.
See [ADR 0004](adr/0004-service-dispatch.md) for dispatch and failure behavior.
