# WebAuthn Related Origin Requests

Authorize related origins to request credentials for a WebAuthn relying party ID. Use it when eligible sign-in pages span multiple origins.

Path `/.well-known/webauthn`. **Core level L2**. Static and dynamic publication is opt-in.

## Quick start

Keep the sample disabled in shared configuration. Replace its illustrative values before enabling a real deployment.

```json
{
  "endpoints": {
    "webauthn": {
      "enabled": false,
      "mode": "static",
      "origins": [
        "https://login.example.net",
        "https://login.example.org:8443"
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

$standard = Standard::WebAuthn;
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

Set `origins` to canonical HTTPS origins for permitted callers. Include a non-default port when the calling origin uses one.

## Development and testing

Use `http://localhost:8085` with the `development` or `testing` profile for local preview. Pass the same profile to each Core API in the workflow. See [publication profiles](../validation-profiles.md) for origin rules and diagnostics.

## Example document

Served as `application/json`.

```json
{"origins":["https://login.example.net","https://login.example.org:8443"]}
```

## Specification and coverage

Core provides L2 publication for the WebAuthn Level 3 Related Origin Requests
document. IANA lists the permanent suffix `webauthn`. The W3C Recommendation
was published on 25 August 2026. Its errata tracker and the Level 4 First
Public Working Draft of 15 September 2026 were consulted for changes
affecting publication. [IANA registry](https://www.iana.org/assignments/well-known-uris/)
[Level 3 Recommendation, sections 4 and 5.11](https://www.w3.org/TR/2026/REC-webauthn-3-20260825/#sctn-validating-related-origins)
[W3C errata tracker](https://github.com/w3c/webauthn/issues)
[Level 4 draft](https://www.w3.org/TR/2026/WD-webauthn-4-20260915/#sctn-validating-related-origins)

## Requirements and coverage

| Level | Requirement | Publisher coverage |
| --- | --- | --- |
| MUST | Serve the related-origin document over HTTPS at the RP ID's well-known URL. | Fixed path `/.well-known/webauthn`. Static and dynamic share the origin policy below. The operator supplies the origin for the exact RP ID. |
| MUST | Serve `application/json` with a top-level object containing a nonempty `origins` array of web-origin strings. | Validated JSON with exact configured string values and order. The library accepts only the `origins` field and canonical HTTPS DNS origins, with optional nondefault ports. |
| MUST | Client discovery uses HTTPS without credentials or a referrer. Every redirect the client follows must use HTTPS. | Managed HTTP serves GET and HEAD directly with 200 and returns 405 for unsupported methods. Managed redirect mode is unavailable. Deployed infrastructure controls anonymous access and any upstream redirects. |
| MUST, SHOULD | A supporting client must handle at least five registrable origin labels and should set an upper bound and advertise `relatedOrigins`. | Client behavior. Core preserves ordering and applies no client label quota. |
| MAY | A relying party can opt into related-origin requests. | Static and dynamic publication are disabled by default. Symfony external mode delegates ownership and emits no local file or route. |

The initial URI has no query or fragment and accepts no discovery parameters.
Level 3 defines no publisher-specific CORS or cache header requirement here.
Core HTTP emits `Cache-Control: no-store` and no CORS header. Static hosting
supplies response headers, including the JSON media type.

## Publication origins

The URL Standard defines HTTPS port 443 and URL host serialization.
[RFC 8615 section 3](https://www.rfc-editor.org/rfc/rfc8615.html#section-3)
[WHATWG URL Standard](https://url.spec.whatwg.org/#url-miscellaneous)

| Property | Level 3 discovery and Core policy |
| --- | --- |
| Scheme | HTTPS is mandatory for discovery. The HTTP localhost allowance in the general RP ID rules applies to ceremony origins and does not change the discovery fetch. |
| Hostname type | The exact requested RP ID, which is a valid domain string. IP literals are unsuitable as RP IDs. Related caller origins are separate entries and do not determine the publication host. |
| Public domain | The discovery URI is derived from the RP ID. Core strict adds a syntactic public-style DNS check. It requires a qualified DNS name and excludes the suffixes `.alt`, `.arpa`, `.example`, `.internal`, `.invalid`, `.local`, `.localhost`, `.onion` and `.test`. This check does not consult the Public Suffix List or establish DNS reachability or ownership. |
| Effective port | The discovery URI is `https://<rp-id>/.well-known/webauthn`. Its omitted port resolves to 443. Explicit `:443` is equivalent for publication and routing. A custom port in a listed caller origin is independent of the discovery port. |
| Canonical representation | Use lowercase scheme and ASCII DNS host, omit the default port and append the exact path. Routing normalizes equivalent authorities. The document has no separate RP ID field. |

Both managed modes reject origins outside strict policy by default.
Development and testing allow valid HTTP or HTTPS preview origins with an
`invalid_origin` warning when the strict policy fails. This includes local
DNS, IPv4, IPv6 and custom ports. All profiles reject malformed origins.
Symfony external mode checks origin syntax and leaves delivery policy to
the external publisher.

The `origins` field keeps the same canonical HTTPS DNS validation in every
profile. Explicit default ports, uppercase spellings, userinfo, paths,
queries and fragments fail. For example, `https://login.example.net` and
`https://login.example.net:8443` are distinct caller origins. The client
compares parsed origins by scheme, host and effective port. At registration
and authentication, the relying party still verifies the received origin
against its expected origin policy and checks the RP ID hash.

## Configuration

Core PHP and CLI JSON/YAML use the same endpoint fields. Replace the sample
origin values with authorized caller origins and enable the resource only
when ready to publish.

For Symfony, place the same `origins` array under the endpoint's `fields`
and select `static` or `dynamic` mode. The full CLI starter and its generated
starter schema include a disabled entry for this endpoint.

## Live verification

Local preview checks configuration, origin policy, path and output. Verify
the deployed RP ID against the application's actual configuration, DNS
resolution from the client network, TLS trust and hostname coverage,
reverse proxy routing, anonymous GET, status, media type, redirects and
cache behavior. A supporting browser must exercise Related Origin Requests
with the intended caller origins, registrable domains and client label
limits. Credential creation and authentication, authenticator behavior,
and relying-party challenge, origin and RP ID verification are outside the
publisher.

## Related standards

[`oauth-authorization-server`](oauth-authorization-server.md), [`oauth-protected-resource`](oauth-protected-resource.md).

## Offline Wire receiver

The receiver preserves all strings and warns on entries outside its URI lexical
profile instead of rejecting adjacent entries. Empty or fully skipped lists are
parsed; a missing/non-array `origins` or non-string item is invalid. No trust or
RP ID authorization follows from parsing. See [receiver limitations](../wire.md#webauthn-and-gpc-receiver-interpretation).
