# gpc.json

Publish an origin-wide Global Privacy Control declaration. Clients can discover the declaration and the date it was last updated.

Path `/.well-known/gpc.json`. **Core level L2**. Static and dynamic publication is opt-in.

## Quick start

Keep the sample disabled in shared configuration. Replace its illustrative values before enabling a real deployment.

```json
{
  "endpoints": {
    "gpc.json": {
      "enabled": false,
      "mode": "static",
      "gpc": false,
      "lastUpdate": "2026-12-01"
    }
  }
}
```

Pass the document fields without `enabled` or `mode` as `$fields` in the PHP example. For static files, pass the whole configuration array to the [static publication API](../static-publishing.md).

```php
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Endpoint;

$standard = Standard::Gpc;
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

Set `gpc` to a boolean and `lastUpdate` to an RFC 3339 date or date-time. Publish the declaration that applies to your origin.

## Development and testing

Use `http://localhost:8085` with the `development` or `testing` profile for local preview. Pass the same profile to each Core API in the workflow. See [publication profiles](../validation-profiles.md) for origin rules and diagnostics.

## Example document

Served as `application/json`.

```json
{"gpc":false,"lastUpdate":"2026-12-01"}
```

## Specification and coverage

Limited L2 authoring and publication for the GPC support representation.
IANA lists the suffix as provisional, registered on 28 January 2022.
The current publication is a W3C Working Draft dated 24 September 2026.
[W3C Working Draft §4](https://www.w3.org/TR/2026/WD-gpc-20260924/#gpc-support-resource)
[IANA well-known URI registry](https://www.iana.org/assignments/well-known-uris/well-known-uris.xhtml)

| Requirement | Library behavior |
| --- | --- |
| An origin MAY publish a declaration. A valid GET receives a successful representation or redirects to one, potentially at another origin. | Explicit opt-in. Static generation and dynamic GET publish the same direct representation. Core also supports HEAD with no body and returns 405 with `Allow: GET, HEAD` for other methods. A deployment can manage a redirect externally. |
| The representation MUST be a JSON object served as `application/json`. | Both publishers produce identical JSON bytes and media type. Set the media type explicitly if needed on the static server. |
| The `gpc` value MUST be boolean to convey the origin's intent. | Requires an explicit boolean, preserving either value. |
| The `lastUpdate` value MUST be an RFC 3339 full-date or date-time to convey when the statement was made. An invalid value leaves the date unknown to readers. | The authoring profile requires a date and accepts full dates and date-times with offsets or UTC, up to six fractional digits and with seconds 00–59. It preserves the supplied value. |
| Readers MUST ignore unknown JSON members. | Core authors declarations. Authoring configuration rejects unknown fields to catch typos. |
| §4 defines no endpoint-specific cache or CORS requirement. | Core dynamic responses use `Cache-Control: no-store`. They add no CORS headers. The static server controls its response headers. |

## Publication origins

| Aspect | Discovery and library rules |
| --- | --- |
| Path | Exactly `/.well-known/gpc.json` relative to the origin server URL. Core uses a case-sensitive path match and adds no query requirements or parameters. |
| Scheme | The draft derives the URI from the origin. Strict library publication requires HTTPS. Development and testing accept HTTP with an `invalid_origin` warning. |
| Hostname type | Core accepts ASCII DNS names, including localhost and Docker service names, IPv4 literals and bracketed IPv6 literals. §4 gives no narrower host requirement. |
| Public domain | §4 gives no public-domain requirement. Core validates syntax without checking DNS, ownership or reachability. |
| Effective port | The URI uses the origin's effective port. Defaults are 80 for HTTP and 443 for HTTPS. All profiles accept valid custom ports, subject to the scheme rule. |
| Canonical representation | Core lowercases the scheme and host, omits the default port and retains custom ports. Routing compares scheme, host and effective port, so an explicit default port is equivalent to an omitted one. The JSON has no origin identifier to compare. |

For a configured origin such as `https://example.com:8443`, clients fetch
`https://example.com:8443/.well-known/gpc.json`.
[HTTP origin rules, RFC 9110 §§4.2–4.3](https://www.rfc-editor.org/rfc/rfc9110.html#section-4.3.1)
[Well-known URI construction, RFC 8615 §3](https://www.rfc-editor.org/rfc/rfc8615.html#section-3)

## Configuration

The CLI full starter template and its schema describe the disabled scaffold.
Enable publication explicitly and supply the origin's actual declaration and
the date it was made. The Core static configuration accepts these fields
directly under the endpoint key.

For dynamic publication, pass the document to `Endpoint::discovery()`.
In Symfony, select `mode: dynamic` and set `gpc` and `lastUpdate` under
`fields`. Symfony external mode leaves ownership with the deployment.

## Deployment and client checks

Local preview verifies the selected origin policy, exact route and
representation. Live verification covers client retrieval and interpretation,
DNS and network reachability, certificate trust and hostname or IP
validation, proxy and server routing, and the final status, media type,
redirect chain and cache behavior. Processing the `Sec-GPC` signal,
browser APIs, and verifying the accuracy or legal effect of an origin's
declaration are outside the publication profile.

## Related standards

[`security.txt`](security.txt.md), [`tdmrep.json`](tdmrep.json.md).

## Offline Wire receiver

`ParseResult::gpc()` separates unknown support from an unknown last-update date.
Missing, wrongly typed or malformed members produce warnings and null assessment
members while retaining the raw tree. These rules follow the receiver behavior
in [GPC WD §4.1](https://www.w3.org/TR/2026/WD-gpc-20260924/#gpc-support-representation).
See [date profile and usage](../wire.md#webauthn-and-gpc-receiver-interpretation).
