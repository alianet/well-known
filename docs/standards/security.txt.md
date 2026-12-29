# security.txt

Give security researchers a predictable place to find your vulnerability reporting contacts. Include disclosure policy links and keep the expiry current.

Path `/.well-known/security.txt`. **Core level L2**. Static and dynamic publication is opt-in.

## Quick start

Keep the sample disabled in shared configuration. Replace its illustrative values before enabling a real deployment.

```json
{
  "endpoints": {
    "security.txt": {
      "enabled": false,
      "mode": "static",
      "contact": [
        "mailto:security@example.com"
      ],
      "expires": "2027-06-01T00:00:00Z",
      "canonical": [
        "https://example.com/.well-known/security.txt"
      ]
    }
  }
}
```

Set `expires` to a future date before enabling it. Pass the document fields without `enabled` or `mode` as `$fields` in the PHP example. For static files, pass the whole configuration array to the [static publication API](../static-publishing.md).

```php
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Endpoint;

$standard = Standard::Security;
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

Set `contact` to supported public contact URIs and `expires` to a future RFC 3339 timestamp. Optional URI lists are `acknowledgments`, `canonical`, `encryption`, `hiring` and `policy`. `preferred_languages` lists language tags. Canonical binds to the exact public URL.

## Development and testing

Use `http://localhost:8085` with the `development` or `testing` profile for local preview. If you include `canonical`, set it to the exact preview URL `http://localhost:8085/.well-known/security.txt`. Use a future expiry. Pass the same profile to each Core API in the workflow. See [publication profiles](../validation-profiles.md) for origin rules and diagnostics.

## Example document

Served as `text/plain; charset=utf-8`.

```text
Contact: mailto:security@example.com
Expires: 2027-06-01T00:00:00Z
Canonical: https://example.com/.well-known/security.txt
```

## Specification and coverage

The permanent IANA suffix `security.txt` refers to RFC 9116, an IETF
Informational RFC published in April 2022. Verified erratum 6946 corrects
the Contact ordering cross-reference. Reported errata 7264 and 7743 concern
the example UTC indicator and line-ending grammar respectively. The
unsigned profile uses LF as explicitly allowed by §2.2 and accepts RFC 3339
timestamps within the supported subset. The RFC has no listed successor or
update. [IANA registry](https://www.iana.org/assignments/well-known-uris)
[RFC 9116](https://www.rfc-editor.org/rfc/rfc9116.html)
[RFC Editor errata](https://errata.rfc-editor.org/search/?rfc_number=9116)

## Publication origins

The authoritative discovery URI is
`https://<domain-or-IP>[:port]/.well-known/security.txt`.
Discovery requires HTTP/1.0 or later and HTTPS. The path is fixed and
discovery requires no query parameters. The document applies to the host
used to retrieve it, with no inheritance across parents or subdomains.
[RFC 9116 §§3–3.1](https://www.rfc-editor.org/rfc/rfc9116.html#section-3)

| Origin property | RFC and Core behavior |
| --- | --- |
| Scheme | RFC discovery uses HTTPS. Core strict requires HTTPS. Development and testing accept syntactically valid HTTP with an origin warning. |
| Host type | Domain names, IPv4 and bracketed IPv6 are supported. Core accepts syntactically valid local DNS names such as `localhost`, `web` and `app.test`. |
| Public domain | The RFC permits IP discovery and specifies no public suffix requirement. Core performs no DNS lookup, ownership check or public reachability check. |
| Effective port | HTTPS defaults to 443 and HTTP preview defaults to 80. The RFC does not impose a fixed port. Core accepts valid explicit ports from 1 to 65535. |
| Canonical representation | Core normalizes scheme and host case and omits the default port in its canonical origin representation. Routing uses scheme, host and effective port. A supplied `Canonical` list must contain the exact configured origin string plus the well-known path. Host case and explicit default port spelling remain significant for that comparison. Core emits the configured strings verbatim. |
| Stricter library rules | Origins use ASCII DNS names or valid IP literals, with no userinfo, trailing slash, path, query or fragment. The exact Canonical match is an authoring error in every profile, enforcing the RFC's client trust recommendation at configuration time. In local profiles, HTTP Canonical entries are permitted only on valid origins with the exact well-known path and produce a document warning. Other web fields still require HTTPS. |

| Mode | Strict | Development | Testing |
| --- | --- | --- | --- |
| Static file | HTTPS | HTTPS or HTTP with warning | HTTPS or HTTP with warning |
| Dynamic HTTP | HTTPS | HTTPS or HTTP with warning | HTTPS or HTTP with warning |
| Symfony external ownership | Valid HTTP(S) origin syntax | Valid HTTP(S) origin syntax | Valid HTTP(S) origin syntax |

Static and dynamic are disabled by default and use the same L2 unsigned
renderer and origin policy. Symfony external ownership delegates publication
and compliance to the operator and creates neither a file nor a route.
Before expiry, Core's dynamic endpoint handles GET and HEAD with status 200,
`Content-Type: text/plain; charset=utf-8` and `Cache-Control: no-store`.
HEAD sends no body. Other methods receive 405 with `Allow: GET, HEAD`.
The query does not change the document, and Core adds no CORS header.
Redirect mode and the legacy root endpoint are outside the Core profile.

## Expiration and rotation

RFC 9116 requires one Expires field and recommends a timestamp less than a
year ahead. It describes when clients should stop using stale data. Core
chooses to make delivery unavailable at the exact expiration instant. A
503 response is library policy. [RFC 9116 §§2.5.5 and 5.3](https://www.rfc-editor.org/rfc/rfc9116.html#section-2.5.5)

- **Static**. Validation, rendering and planning evaluate the declared
  expiry against the operation's clock. At or after expiry they reject
  the document. Generated files remain on disk and a web server can keep
  serving them. Schedule a review before the deployed Expires timestamp,
  choose a replacement timestamp, validate and preview the plan, then
  regenerate and verify the resulting file. The manifest tracks file
  ownership with hashes and has no expiry schedule.
- **Dynamic**. Resolver construction checks fields and origin and renders
  the bytes of a fresh document once. Each matched GET or HEAD compares
  the configured deadline with the current clock. At and after the
  deadline, an otherwise valid document returns an empty 503 with
  `Cache-Control: no-store`, including when the resolver first starts
  with expired configuration. The endpoint remains scoped to its exact
  origin and path. Malformed configuration raises its usual error.
  Use `Standard::validate()` or publication assessment to obtain the
  `expired` diagnostic during deployment checks.
- **Reload**. Update configuration with reviewed reporting details and
  an explicit future timestamp, then rebuild the resolver. A persistent
  process must replace its resolver to see the revised configuration.
  Each request uses wall time unless the caller supplies `now` to
  `EndpointResolver::resolve()`. In tests pass explicit instants both
  to endpoint construction and to resolution. Keep worker clocks
  synchronized.

Both publication modes preserve the text of the configured Expires field.
The same expiry rule applies in production and preview profiles.

## Requirements matrix

| Requirement | Coverage and limitations |
| --- | --- |
| MUST provide at least one Contact and exactly one Expires | Required nonempty `contact` list and scalar `expires`. Golden and negative fixtures cover both. |
| MUST use valid Contact URIs and HTTPS for web URIs | HTTPS without credentials, one simple mailbox per `mailto:` URI with supported local-part percent escapes, or global `tel:` with visual separators and optional numeric extension. Mail headers, local telephone contexts and other URI schemes are outside the subset. Tests cover exact ordered output, invalid authorities, malformed escapes and control characters. |
| MUST use an RFC 3339 expiration | Calendar-valid date-time with offset and up to six fractional digits. Leap seconds are outside the subset. Validation and standalone rendering reject stale values. Dynamic HTTP checks the deadline for each GET or HEAD. Tests cover missing, invalid and stale values. |
| SHOULD list contacts in preference order and expire in less than a year | The renderer preserves order and warns at one year or later. Fixed-clock tests cover the warning. |
| MUST use one Preferred-Languages field when supplied | A nonempty list of two- or three-letter language codes, optionally with a region, produces one comma-separated line. The golden fixture covers ordering. Full BCP 47 coverage is outside the subset. |
| MUST serve UTF-8 plain text at the discovery path over HTTPS | The golden fixture and publication matrix check ASCII-compatible UTF-8 bytes with LF, media type, exact path and scheme policy. TLS and HTTP version are live checks. |
| SHOULD distrust a document retrieved from an unlisted URI when Canonical is present | Both publication modes enforce the exact configured URI membership rule and preserve entry spelling. Routing treats explicit and implicit default ports as equivalent. Client comparison against the actual retrieval URI remains a deployment check. |
| SHOULD provide a disclosure Policy and use encryption for email | Optional URI lists include `acknowledgments`, `canonical`, `encryption`, `hiring` and `policy`. The golden fixture includes Policy and a negative fixture rejects inline encryption material. Link only to public encryption material. |
| MUST use registered well-known suffixes for referenced well-known resources | Publisher responsibility under §6. The renderer does not verify references against IANA. |
| SHOULD sign with OpenPGP and use Canonical when signed | Unsigned authoring only. OpenPGP generation and verification, supplied signed bytes, comments and extension fields are outside the profile. |
| MAY expose a legacy root copy or redirect | If both locations exist, clients must prefer the well-known path. Configure legacy aliases or redirects at deployment and review the full redirect chain. |

## Configuration

The CLI starter template and its schema describe a disabled static entry.
Supply real public values when enabling an endpoint.

For dynamic publication, use the same fields with `Endpoint::discovery()`.
In Symfony, select `mode: dynamic` and place document values under `fields`.
Use the same configured origin spelling for both modes.

## Live verification

Local preview checks configuration, renderer output and routing. A live
client must reach the intended domain or IP and verify the actual discovery
URL, redirect chain, HTTP version and response headers. Verify server and
proxy routing, public DNS and network reachability where intended, and TLS
chain, hostname or IP identity and client trust behavior. RFC 9116 §5.7
describes DNS-ID matching while §3 permits IP discovery. Check the actual
client's certificate matching behavior for IP deployments. Static hosting
must supply the content type and UTF-8 charset. Operators must refresh
Expires before it elapses, regenerate static files or refresh long-lived HTTP
workers, keep reporting links reachable and verify any OpenPGP signature with
a trusted key. [RFC 9116 §§3–5](https://www.rfc-editor.org/rfc/rfc9116.html#section-3)

## Wire consumption

The unreleased [TextParser](../wire.md#text-files) reads unsigned or
OpenPGP-framed files, preserves ordered contacts and extensions, and checks
syntax without verifying signatures, freshness or canonical retrieval identity.
It has a broader URI syntax profile than the publication subset above.

A syntactically valid `Contact` is **not permission to render an active link**.
The consuming application must enforce its own scheme allowlist, reject userinfo
where required and escape output for its display context. The reader can retain
non-web schemes and HTTPS URIs containing userinfo. Display them as escaped
plain text until application policy approves activation. Strict parsing does
not replace these controls; Development and Testing keep the same boundary.

## Related standards

[`gpc.json`](gpc.json.md), [`tdmrep.json`](tdmrep.json.md).
