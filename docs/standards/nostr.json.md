# Nostr DNS-based identifiers

Map local Nostr names to public keys under a domain. Relay hints can help clients reach the corresponding profiles.

Path `/.well-known/nostr.json`. **Core level L2**. Static and dynamic publication is opt-in.

## Quick start

Keep the sample disabled in shared configuration. Replace its illustrative values before enabling a real deployment.

```json
{
  "endpoints": {
    "nostr.json": {
      "enabled": false,
      "mode": "static",
      "names": {
        "alice": "b0635d6a9851d3aed0cd6c495b282167acf761729078d975fc341b22650b07b9"
      },
      "relays": {
        "b0635d6a9851d3aed0cd6c495b282167acf761729078d975fc341b22650b07b9": [
          "wss://relay.example.com"
        ]
      }
    }
  }
}
```

Pass the document fields without `enabled` or `mode` as `$fields` in the PHP example. For static files, pass the whole configuration array to the [static publication API](../static-publishing.md).

```php
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Endpoint;

$standard = Standard::Nostr;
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

Set `names` to local names mapped to 64-digit lowercase hexadecimal public keys. Optional `relays` maps published public keys to WebSocket relay URLs.

## Development and testing

Use `http://localhost:8085` with the `development` or `testing` profile for local preview. Pass the same profile to each Core API in the workflow. See [publication profiles](../validation-profiles.md) for origin rules and diagnostics.

## Example document

Served as `application/json`.

```json
{"names":{"alice":"b0635d6a9851d3aed0cd6c495b282167acf761729078d975fc341b22650b07b9"},"relays":{"b0635d6a9851d3aed0cd6c495b282167acf761729078d975fc341b22650b07b9":["wss://relay.example.com"]}}
```

## Specification and coverage

Core provides **L2** static and dynamic publication for NIP-05. Both modes
serve the same complete public mapping and are disabled by default.
The HTTP response is pre-rendered from configuration. The request query
does not affect the bytes, so clients can look up an exact name in the
`names` object as they would with a static file.

[The IANA registry](https://www.iana.org/assignments/well-known-uris/)
lists `nostr.json` as provisional, registered on 2024-03-18.
[NIP-05](https://github.com/nostr-protocol/nips/blob/master/05.md) is the
unversioned, final and optional Nostr specification. Core reviewed the
current text and [revision history](https://github.com/nostr-protocol/nips/commits/master/05.md)
on 2026-12-02, including the 2026-02-03 clarification requiring lowercase
names and hexadecimal keys. [NIP-01](https://github.com/nostr-protocol/nips/blob/master/01.md#events-and-signatures)
defines the 32-byte public key used in the response.

## Requirements

| Requirement | Level | Publication behavior or scope |
| --- | --- | --- |
| Discover via GET at `https://<domain>/.well-known/nostr.json?name=<local-part>`. | Discovery procedure | The exact path serves HTTP 200 with `application/json`. Both modes serve the full document for any query. HEAD returns the same headers and an empty body in dynamic mode. Other methods return 405 with `Allow: GET, HEAD`. |
| Use only lowercase ASCII letters, digits, hyphens, underscores and dots in the local part. | MUST | The name is a nonempty object key and is serialized verbatim. Numeric names remain JSON object keys and leading zeros remain significant. |
| Serve a JSON object with a `names` object mapping names to public keys. Keys use lowercase hexadecimal. | SHOULD for the response shape, MUST for lowercase hex | Requires `names`, validates each value as exactly 64 lowercase hex characters and preserves the exact value. Operators supply public keys. Format checks alone cannot distinguish a raw hex private key from a public key. |
| Include optional `relays` keyed by public key, and include available hints when serving a query-specific reply. | Recommended, SHOULD for query-specific replies | Optional `relays` maps exact public keys to lists of `ws://` or `wss://` URLs. The library requires valid authorities and rejects credentials, fragments and control characters. URLs are preserved and never fetched. The complete response includes all configured hints. |
| Do not redirect discovery requests. Fetchers must ignore redirects. | MUST NOT and MUST | Core emits no redirects for this route and rejects redirect configuration. Static hosting and intermediaries must deliver the discovery path directly. Fetcher behavior is client-side. |
| Enable wildcard CORS for browser clients. | SHOULD | Dynamic responses use `Access-Control-Allow-Origin: *`. Generated Apache and Nginx snippets set that header, the JSON media type and `Cache-Control: no-store`. Configure them on other static hosts. |
| A client may display `_@domain` as the domain alone. | MAY | `_` is an ordinary exact key in the document. Display is client-side. |
| Compare the exact returned public key with the kind 0 event author and keep follow references keyed by public key. | Client behavior, MUST for follow references | Core publishes the mapping. Event retrieval, signature validation, identifier comparison against live profiles, follow behavior and reverse discovery are client responsibilities. |
| Cache behavior. | Library policy | Dynamic responses use `Cache-Control: no-store`. NIP-05 defines no cache lifetime. Static hosts control their response cache policy. |

## Publication origins

| Component | NIP-05 discovery | Core strict publication policy |
| --- | --- | --- |
| Scheme | HTTPS. | Requires HTTPS. |
| Hostname type | DNS-based identifier, with the identifier's domain used as the discovery host. The email-like domain does not encode a port. | Requires an ASCII-qualified DNS hostname. IP literals and single-label names are preview-only. |
| Public domain | Internet clients must be able to resolve and reach the advertised domain. NIP-05 supplies no offline public-suffix or registration test. | Requires a public-style DNS name as an offline library policy. Core also excludes suffixes `alt`, `arpa`, `example`, `internal`, `invalid`, `local`, `localhost`, `onion` and `test`. |
| Effective port | The published URI has no explicit port, yielding HTTPS port 443. | Requires effective port 443 and accepts explicit `:443`. |
| Canonical representation | The discovery URI uses the domain and exact local part from the identifier. Neither is stored as a complete URI in the document. | Core lowercases the parsed scheme and host, omits the scheme's default port in the canonical origin and uses scheme, host and effective port for routing isolation. Document names and keys are preserved exactly. |

Both managed modes use this policy. Explicit `development` and `testing`
profiles accept valid HTTP(S) previews on localhost, local DNS names, IPv4,
IPv6 and custom ports, with an `invalid_origin` warning when outside the
strict policy. Origin syntax, exact path matching, structural validation and
tenant isolation apply in every profile. Symfony's external mode delegates
delivery to infrastructure and registers neither a file nor a route.

## Configuration

CLI and Core static configuration use the `endpoints` map in the [quick start](#quick-start). The CLI
full template and starter schema include the disabled entry. The example
uses the specification's public test key. Supply only public mappings and
relay URLs intended for the whole Internet before enabling the endpoint.

Provide `names` and `relays` as maps. Core takes their normalized PHP array
representation and renders JSON objects even when a map is empty or has
only consecutive numeric names. The mapping is public in its entirety,
including on requests for an unknown name.

For Symfony, place the endpoint under `well_known.endpoints`, set
`well_known.origin` explicitly, choose `mode: dynamic` or `mode: static`,
and put `names` and optional `relays` under the endpoint's `fields` key.

Local preview verifies origin and document syntax, configured routing and
rendering. Deployment verification covers public DNS control and resolution,
port reachability, certificate trust and hostname identity, TLS negotiation,
proxy and CDN routing, effective MIME and CORS headers, cache behavior and
direct delivery without redirects. Live interoperability checks use the
target Nostr clients and the real kind 0 event and confirm that relay hints
lead to the relevant profile. Core performs no live lookups or cryptographic
key or event verification.

## Related standards

[`oauth-authorization-server`](oauth-authorization-server.md), [`oauth-protected-resource`](oauth-protected-resource.md).
