# CalDAV discovery

Help calendar clients locate a CalDAV service at another path. The endpoint redirects discovery requests to the configured service.

Path `/.well-known/caldav`. **Core level L3**. Redirect publication is opt-in.

Configure the public origin and the redirect location when constructing the resolver below. The destination must be a safe root-relative path or an HTTPS URL.

## Development and testing

Use `http://localhost:8085` with the `development` or `testing` profile for local preview. Pass the same profile to each Core API in the workflow. See [publication profiles](../validation-profiles.md) for origin rules and diagnostics.

## Example HTTP response

```http
HTTP/1.1 307 Temporary Redirect
Location: /servlet/caldav
Cache-Control: no-cache
```

## Specification and coverage

IANA permanently registers `caldav` under IETF change control. The governing
specification is RFC 6764, an IETF Proposed Standard published in February
2013. It updates RFC 4791. The IETF Datatracker lists no RFC updating RFC 6764,
and the RFC Editor returned no matching errata in the 2026-12-01 review.
[RFC 6764](https://www.rfc-editor.org/rfc/rfc6764.html) ·
[IETF Datatracker](https://datatracker.ietf.org/doc/rfc6764/) ·
[RFC Editor errata](https://errata.rfc-editor.org/search/?rfc_number=6764) ·
[IANA registry](https://www.iana.org/assignments/well-known-uris/well-known-uris.xhtml)

## Requirements and coverage

| Level | Requirement | Coverage |
| --- | --- | --- |
| MUST, §5 | Redirect requests for the discovery resource to the actual service context path. | The exact `/.well-known/caldav` path returns 307 and the configured `Location` for GET, HEAD, OPTIONS and PROPFIND. Other methods receive 405 with `Allow`. 307 lets the client preserve the PROPFIND method and body. |
| MUST, §5 | Keep the actual service at a separate URI. | Targets under `/.well-known` are rejected. The deployer supplies the real context path and operates the service there. |
| SHOULD, §5 | Set a cache policy appropriate for the redirect. | Core sends `Cache-Control: no-cache` to require revalidation before reuse. |
| MAY, §5 | Authenticate at discovery before redirecting to a user-specific context path. | This profile serves a public, deployment-configured redirect. Authentication at discovery is outside its scope. |
| MUST, §§5–6 | The client follows redirects during bootstrap. | Client redirect handling, DNS lookups and principal discovery are outside this server-side profile. |
| MUST / SHOULD, §§7–8 | Authenticate requests that retrieve the current user principal. Supply verifiable certificates when using TLS and configure relevant certificate identities. | These are responsibilities of the destination service and TLS infrastructure. |
| MUST, §4, when publishing a TXT path | The advertised path identifies the real service context. Clients use that path when supplied. | SRV/TXT publication and consistency with the redirect are deployment responsibilities. |

This is **L3** for the public redirect. Use HTTP redirect mode or manage the
resource externally. The static document generator and CLI server snippet
generator do not publish this redirect. There is no static payload to compare
against the HTTP result. The response has an empty body and Core sets no media
type or CORS headers. The adapter or web server may add its own default headers.

## Discovery URI and origin policy

The discovery URI is `<origin>/.well-known/caldav` when bootstrap uses the
well-known path. Configure the origin the client reaches, using the following
distinctions. [RFC 6764 §§3–6](https://www.rfc-editor.org/rfc/rfc6764.html#section-3) ·
[RFC 8615 §3](https://www.rfc-editor.org/rfc/rfc8615.html#section-3) ·
[RFC 9110 §§4.2–4.3](https://www.rfc-editor.org/rfc/rfc9110.html#section-4.2)

| Component | Discovery specification | Core publication policy |
| --- | --- | --- |
| Scheme | HTTPS for `_caldavs._tcp` and HTTP for `_caldav._tcp`. Without SRV, the client tries TLS first. | Strict requires HTTPS as a library deployment policy. Development and testing accept HTTP with a policy warning. |
| Hostname type | SRV supplies a target FQDN. Manual discovery uses the configured service address, and client support for other address forms can vary. | Every profile accepts syntactically valid ASCII DNS names, including single-label local names, IPv4 and bracketed IPv6. Acceptance of an IP literal as an origin does not make it an SRV target. |
| Public domain | The RFC describes both local networks and other domains. The target must be reachable and usable by the intended clients. | Core performs no public DNS, ownership or reachability checks. |
| Effective port | The SRV record or manual configuration can provide a port. HTTP defaults to 80 and HTTPS to 443. | Any valid port from 1 to 65535 is accepted. Scheme, host and effective port must match the configured origin. |
| Canonical representation | The path is exactly `/.well-known/caldav`. HTTP URI normalization treats scheme and host case and explicit default port spelling as equivalent. | Core lowercases scheme and host and omits the default port in the canonical origin. It compares the request path exactly, preserves the configured Location text and treats different effective ports as separate origins. |

| Mode | Strict | Development | Testing |
| --- | --- | --- | --- |
| Redirect | Valid HTTPS origin | Valid HTTPS or HTTP origin | Valid HTTPS or HTTP origin |
| External | Deployment-managed | Deployment-managed | Deployment-managed |
| Static file or dynamic document | Unavailable | Unavailable | Unavailable |

Every profile rejects malformed origins. There is no request query
parameter. Core ignores request queries and sends the configured
`Location` verbatim. Give it a safe root-relative path or a validated
absolute HTTPS URL with a DNS hostname. Use a root-relative target for
a local HTTP context path. These destination rules apply in every profile.
Core rejects credentials, fragments, traversal, control characters and
targets under `/.well-known`. It never contacts the target.

## Configuration

See [redirect configuration](../authoring-schema.md#redirects) for array input and publication assessment.

Core opt-in example.

```php
use Alianet\WellKnown\Http\Endpoint;
use Alianet\WellKnown\Http\EndpointResolver;
use Alianet\WellKnown\Http\Route;

$resolver = new EndpointResolver([
    'https://calendar.example:8443' => [
        Endpoint::redirect(Route::CalDav, '/servlet/caldav'),
    ],
]);
```

For Core local development, pass
`Alianet\WellKnown\Document\ValidationProfile::Development` as the third
argument to `Endpoint::redirect()`.

Symfony configuration example, disabled by default.

```yaml
well_known:
    origin: 'https://calendar.example:8443'
    endpoints:
        caldav:
            enabled: false
            mode: redirect
            location: /servlet/caldav
```

The existing Bundle schema also allows a Symfony `route` in place of
`location`. For local use, select an HTTP origin and set the existing
`validation_profile` to `development` or `testing`.


## Live deployment checks

Use a real client to verify discovery and the 307 redirect with a PROPFIND
request. Client handling of the method, request body, credentials and
authentication challenges depends on the client and the destination.
Check DNS resolution, SRV priority and weight, and any TXT path override
from the intended network. Verify TLS trust and the service identity the
client expects on each HTTPS connection. At the reverse proxy or web
server, verify the client-visible origin, method and path forwarding,
header handling and access to the actual CalDAV context. The in-process
preview exercises routing and response construction. Principal discovery
and authenticated calendar access require a live destination service.
[RFC 6764 §§6–8](https://www.rfc-editor.org/rfc/rfc6764.html#section-6) ·
[RFC 9525](https://www.rfc-editor.org/rfc/rfc9525.html)

## Related standards

[`carddav`](carddav.md).
