# Matrix server discovery

Delegate Matrix federation connections to a destination host and optional port. Use it when the public Matrix server name and federation listener differ.

Path `/.well-known/matrix/server`. **Core level L2**. Static and dynamic publication is opt-in.

## Quick start

Keep the sample disabled in shared configuration. Replace its illustrative values before enabling a real deployment.

```json
{
  "endpoints": {
    "matrix/server": {
      "enabled": false,
      "mode": "static",
      "server": "federation.example.com:8448"
    }
  }
}
```

Pass the document fields without `enabled` or `mode` as `$fields` in the PHP example. For static files, pass the whole configuration array to the [static publication API](../static-publishing.md).

```php
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Endpoint;

$standard = Standard::MatrixServer;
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

Set `server` to the federation destination hostname or IP literal, optionally with a port. Bracket IPv6 literals.

## Development and testing

Use `http://localhost:8085` with the `development` or `testing` profile for local preview. Pass the same profile to each Core API in the workflow. See [publication profiles](../validation-profiles.md) for origin rules and diagnostics.

## Example document

Served as `application/json`.

```json
{"m.server":"federation.example.com:8448"}
```

The renderer emits this body without a trailing newline.

## Specification and coverage

Core provides an opt-in L2 document at `/.well-known/matrix/server`. It
supports static files and dynamic HTTP. Symfony can also leave the resource
under external management. Managed redirects are outside the profile.

The [IANA registry](https://www.iana.org/assignments/well-known-uris/well-known-uris.xhtml)
lists the permanent parent suffix `matrix`. The reviewed source is the
[Matrix Server-Server API v1.19](https://spec.matrix.org/v1.19/server-server-api/#getwell-knownmatrixserver),
released [2026-07-08](https://matrix.org/blog/2026/07/08/matrix-v1.19-release/).
The related [server-name grammar](https://spec.matrix.org/v1.19/appendices/#server-name)
and [unstable discovery section](https://spec.matrix.org/unstable/server-server-api/#resolving-server-names)
were reviewed on 2026-12-02. The unstable text had the same initial authority
and delegation rules.

## Publication origins

| Property | Requirement and Core behavior |
| --- | --- |
| Scheme | Initial discovery uses HTTPS. Strict requires HTTPS. |
| Hostname type | The initial URI uses the original Matrix server name's DNS hostname. Federation skips well-known for a server name containing an IP literal or an explicit port. The delegated `m.server` can itself contain a DNS name, IPv4 or bracketed IPv6. |
| Public domain | Public federation needs a name that remote peers can resolve and reach. Core checks syntax offline and accepts local DNS names such as `localhost` and `matrix` over HTTPS on port 443 even in strict mode. |
| Effective port | Initial HTTPS discovery uses 443. A configured HTTPS origin with explicit `:443` is equivalent for routing. An explicit port in the original **Matrix server name** triggers the direct federation branch even when that port is 443. Port 8448 is a federation fallback port. |
| Canonical representation | The discovery URI is `https://<hostname>/.well-known/matrix/server`, with no query or trailing slash. Core lowercases the scheme and host in its routing origin, compares the effective port, and omits the default port from the canonical representation. The advertised server name keeps its exact spelling, including letter case, IPv6 notation and explicit ports. Matrix treats server names as case-sensitive identifiers. Core uses the configured origin for routing and imposes no equality check between it and the delegation target. |

The same publication policy applies to static and dynamic modes. Explicit
`development` and `testing` accept otherwise valid HTTP, IP literals and
non-default ports with an origin warning. Malformed origins and invalid
delegation values fail in every profile. Preview can confirm that the resource
renders and routes locally.

## Requirements and coverage

| Level | Requirement | Coverage |
| --- | --- | --- |
| Required | Unauthenticated GET returns 200 with a JSON object containing string `m.server` in server-name syntax. The request has no defined parameters or body. | Exact path and shared rendering. The `server` field accepts a DNS name, IPv4 or bracketed IPv6 and an optional port. |
| Required | Preserve case-sensitive server names. | The renderer preserves the entire supplied value. The publisher does not parse or compare Matrix user IDs. |
| SHOULD | Send `application/json`. Receiving servers parse JSON regardless of content type. | Dynamic HTTP sends the header. Static plans carry the media type for the web server. Client parsing is outside the profile. |
| SHOULD | Requesting servers follow 30x redirects without loops, validate TLS and respect discovery cache headers. The recommended default client cache lifetime is 24 hours. | Dynamic HTTP adds `Cache-Control: public, max-age=86400` as a library policy. Generated Apache and Nginx snippets apply the same cache lifetime. Redirect following, cache limits, errors and backoff belong to the requesting homeserver. |
| Recommendation | Use lowercase names and keep the full name within 230 characters. | These are naming recommendations. Core preserves case and applies the DNS validator and the one-to-five digit port syntax. |
| Library policy | Require a usable port in the range 1–65535 and conventional ASCII hostname syntax with an alphabetic start to the final DNS label, or a valid IP literal. | The existing hostname and IP filters also reject ambiguous numeric IPv4 spellings. URLs, paths, credentials, scope IDs, control characters and additional document fields are rejected. |
| Library HTTP policy | Serve HEAD with the GET headers and an empty body. | Other methods receive 405. This server-to-server resource has no CORS requirement and the publisher adds no CORS headers. |

## Configuration

The CLI full template and its schema include a disabled `matrix/server` entry.
Set `enabled` to true only after providing the real delegation target.

With Symfony, place `server` under `fields` in static mode or directly under
the endpoint in dynamic mode. In Core, use `Standard::MatrixServer` with
`PublicationPlan` or `Endpoint::discovery()`. The existing
`Endpoint::matrixServer()` factory renders through the same definition.

## Live verification

Local checks cover origin policy, exact document bytes, method handling and
routing. Live verification requires a remote homeserver using the real
original server name, valid discovery and federation certificates with the
expected names and trust chain, SNI and Host handling, DNS and SRV behavior,
and reachability of both discovery and delegated endpoints. Verify reverse
proxy origin forwarding and the actual web server's status, MIME and cache
headers on the public URL. Redirects, fallback discovery and successful
federation require live client or deployment checks. The publisher has no
federation, signing or key-management role.

## Related standards

[`matrix/client`](matrix-client.md), [`nodeinfo`](nodeinfo.md).
