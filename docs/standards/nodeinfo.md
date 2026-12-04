# NodeInfo 2.1 discovery

Advertise links to NodeInfo 2.1 metadata. A discovery client follows these URLs to learn about an independently hosted server.

Path `/.well-known/nodeinfo`. **Core level L2**. Static and dynamic publication is opt-in.

## Quick start

Keep the sample disabled in shared configuration. Replace its illustrative values before enabling a real deployment.

```json
{
  "endpoints": {
    "nodeinfo": {
      "enabled": false,
      "mode": "static",
      "urls": [
        "https://social.example.com/nodeinfo/2.1"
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

$standard = Standard::NodeInfo;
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

Set `urls` to the NodeInfo 2.1 schema document URLs.

## Development and testing

Use `http://localhost:8085` with the `development` or `testing` profile for local preview. Pass the same profile to each Core API in the workflow. See [publication profiles](../validation-profiles.md) for origin rules and diagnostics.

## Example document

Served as `application/json`.

```json
{"links":[{"rel":"http://nodeinfo.diaspora.software/ns/schema/2.1","href":"https://social.example.com/nodeinfo/2.1"}]}
```

## Specification and coverage

The NodeInfo Developer Community publishes protocol version 2.1. The
protocol page is undated. IANA lists the provisional `nodeinfo` suffix
with a registration date of 29 July 2024. The published protocol and the
maintainer's current protocol source agreed on discovery and retrieval
when checked on 2 December 2026.
[Protocol](https://nodeinfo.diaspora.software/protocol.html#discovery)
[Maintainer source](https://github.com/jhass/nodeinfo/blob/main/PROTOCOL.md)
[IANA registration](https://www.iana.org/assignments/well-known-uris/)

Core implements L2 discovery authoring and publication for schema 2.1.
Static generation and dynamic serving use the same validated JSON
representation. Enable publication explicitly. Symfony external mode
can leave the path under deployment ownership and creates neither a
generated file nor an application route.

| Requirement | Profile behavior |
| --- | --- |
| Server MUST publish a JRD at `/.well-known/nodeinfo` with links to the supported documents | Core publishes at this exact root path with no required query parameters. Dynamic requests ignore the query. `urls` is a nonempty ordered list of absolute schema URLs. Every link carries the exact relation `http://nodeinfo.diaspora.software/ns/schema/2.1`. The URLs can point to another origin and are emitted verbatim. Versions 1.0, 1.1 and 2.0 are outside this authoring profile. |
| Discovery uses `application/json` | Static publication provides the media type for the web server to apply. Dynamic GET returns 200 with that type, and HEAD returns the same headers and an empty body. Other methods return 405 with `Allow: GET, HEAD`. The dynamic route uses `Cache-Control: no-store` and sends no CORS headers. NodeInfo specifies no cache lifetime, CORS behavior or discovery negotiation for other media types. |
| Client SHOULD try HTTPS first, fall back to HTTP on connection or certificate validation errors, and follow redirects | Client retry and redirect behavior is outside the profile. Core serves a direct response and offers no NodeInfo redirect mode. An externally managed endpoint can apply its own redirect behavior. |
| Client SHOULD stop on 400 or 404, MAY mark the host unsupported, SHOULD retry on 500 and SHOULD select the highest supported schema version | These are client behaviors. Core supplies the 2.1 relation. |
| For the linked payload, the server MUST support JSON, SHOULD send the versioned schema profile on `Content-Type` and MAY offer more representations. The client SHOULD request JSON. | The operator supplies the referenced 2.1 JSON and its response headers. Core publishes and validates the discovery document without retrieving, validating or serving the payload. |

## Publication origins

The authoritative discovery URI uses the target host at
`/.well-known/nodeinfo`. The protocol illustrates HTTPS on
`example.org` and describes client HTTP fallback. It gives no extra
authority construction rule.

| Origin property | Protocol and Core policy |
| --- | --- |
| Scheme | The protocol describes HTTPS first and HTTP fallback. Core's stricter production policy requires HTTPS for both the discovery origin and each advertised URL. Development and testing accept HTTP with origin and field diagnostics where applicable. |
| Hostname type | The protocol refers to a host and uses DNS in its example. Core accepts syntactically valid public or local ASCII DNS names, IPv4 and bracketed IPv6 in all profiles. |
| Public domain | The protocol defines no public-domain suffix constraint. The intended client must be able to resolve and reach both the discovery origin and advertised targets. |
| Effective port | The protocol specifies no fixed port. Core accepts ports 1–65535 and compares omitted ports as 443 for HTTPS and 80 for HTTP. A custom port remains part of the routing identity. Verify that real clients use the expected port. |
| Canonical representation | The protocol specifies no origin serialization rule. Core lowercases the scheme and host and omits the scheme's default port in its canonical origin representation. Routing uses scheme, host and effective port. Core preserves configured `href` values and emits the fixed relation verbatim. |

Origins exclude credentials, paths, queries and fragments. Schema
URLs can include paths and queries. Core rejects user information,
fragments, control characters, malformed escapes and ambiguous hosts in
schema URLs. The rendered discovery document is capped at 256 KiB. Use
public metadata URLs and keep sensitive values out of paths and queries.

## Configuration

Core and CLI accept the [quick start](#quick-start) static configuration. In Symfony, set
`mode: dynamic` for HTTP publishing and place `urls` under `fields`.
The CLI's `federation` profile, full template and starter schema include
the disabled NodeInfo entry.

Replace the example URL before enabling publication. For a local
preview, set the validation profile to `development` or `testing`
and configure a reachable local URL such as
`http://web:8080/nodeinfo/2.1`.

## Deployment checks

Local preview checks configuration, route matching, response metadata
and the generated bytes. On deployment, verify DNS resolution or IP
reachability, port selection, TLS trust and hostname or IP certificate
matching, trusted proxy handling, and the status, redirects, MIME type
and caching at the web server or CDN. Use a target client to verify
discovery, version selection, retrieval of the linked payload and its
schema and profile media type. For static hosting, configure the
extensionless file's media type and HTTP behavior on the web server.

## Related standards

[`matrix/server`](matrix-server.md), [`webfinger`](webfinger.md).
