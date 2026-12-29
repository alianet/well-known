# did:web domain document

Publish the domain-level document for a did:web identifier. Resolvers can read its identifier and any published verification methods.

Path `/.well-known/did.json`. **Core level L2**. Static and dynamic publication is opt-in.

## Quick start

Keep the sample disabled in shared configuration. Replace its illustrative values before enabling a real deployment.

```json
{
  "endpoints": {
    "did.json": {
      "enabled": false,
      "mode": "static",
      "id": "did:web:id.example.com"
    }
  }
}
```

Pass the document fields without `enabled` or `mode` as `$fields` in the PHP example. For static files, pass the whole configuration array to the [static publication API](../static-publishing.md).

```php
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Endpoint;

$standard = Standard::DidWeb;
$origin = 'https://id.example.com';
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

Set `id` to the exact domain DID, including %3A followed by the port when required. Optional `verificationMethod` objects use public JWKs. See the supported verification relationships below.

## Development and testing

Use `http://localhost:8085` with the `development` or `testing` profile for local preview. Use a DNS hostname such as `localhost` and set `id` to `did:web:localhost%3A8085`. IP literals remain invalid. Pass the same profile to each Core API in the workflow. See [publication profiles](../validation-profiles.md) for origin rules and diagnostics.

## Example document

Served as `application/json`.

```json
{"id":"did:web:id.example.com"}
```

## Specification and coverage

`did.json` supports **L2** static and dynamic publication for a hostname-level
`did:web` identifier. Enable it explicitly. Both modes publish the same
plain JSON representation at `/.well-known/did.json`.

Sources reviewed on 2026-12-01 were the unversioned, unofficial W3C Credentials Community Group
[did:web method draft](https://w3c-ccg.github.io/did-method-web/), its
[IANA provisional registration](https://www.iana.org/assignments/well-known-uris/)
(2023-01-31), and [DID Core 1.0](https://www.w3.org/TR/2022/REC-did-core-20220719/)
(W3C Recommendation, 2022-07-19). DID Core 1.1 was a
[Candidate Recommendation Snapshot](https://www.w3.org/TR/2026/CR-did-1.1-20260305/).
The method draft references 1.0. The 1.0 errata link returned HTTP 404 during
review.

## Requirements

| Requirement | Level | Publication behavior or deployment responsibility |
| --- | --- | --- |
| Resolve the domain DID with secure HTTPS GET at `https://<domain>/.well-known/did.json`. | MUST | Static target and HTTP route use this path. HTTP GET returns 200, HEAD returns the same headers with an empty body, other methods return 405. There are no defined query parameters. |
| Use a fully qualified DNS name with a matching TLS certificate. The DID authority excludes IP literals. | MUST | Strict checks DNS syntax and HTTPS. IP literals are rejected in all three profiles. DNS, certificate identity, trust and negotiation are deployment checks. |
| Include an optional port using a percent-encoded colon. | MAY / MUST if present | Both modes allow a custom port and require it in the identifier. The library uses uppercase `%3A` and decimal ports without leading zeros. |
| Match the retrieved document's ID to the requested DID. Use absolute DID URLs inside the document. | MUST | The publisher checks the exact hostname-level identifier against the configured authority. Method URLs, controllers and references are checked against the exact document ID. The resolver compares the requested ID with the live response. |
| Use the JSON or JSON-LD processing rules appropriate to the document. | SHOULD | Both modes emit `application/json` with no `@context`. JSON-LD processing and content negotiation are outside this profile. |
| Publish public verification material only. | MUST | The allowlisted public JWK subset rejects private members, symmetric keys and arbitrary extra fields. |
| Optionally place a path-bearing DID at `/<path>/did.json`. | MAY | Path-bearing identifiers and routes are outside this hostname-level profile. |
| Support cross-origin browser resolution where needed. | SHOULD | Dynamic responses supply `Access-Control-Allow-Origin: *`. Configure this header on static hosts for browser clients. |
| Follow applicable TLS guidance and use DNS over HTTPS where recommended. | MUST / SHOULD | Live TLS, DNS and resolver transport are outside the library. |
| Add integrity protections such as hashlinks. | MAY | Resolver and deployment concern. No hashlinks or proof processing. |

Both modes publish directly. Core provides no redirect mode for this
resource, and the draft specifies no redirect or cache contract. Dynamic
responses use `Cache-Control: no-store`. Static MIME, caching and CORS headers
come from the web server.

## Publication origins

| Dimension | Strict | Development | Testing |
| --- | --- | --- | --- |
| Scheme | HTTPS | HTTP or HTTPS | HTTP or HTTPS |
| Host type | Qualified DNS | DNS, including localhost and Docker service names | Same as development |
| Public domain | A dotted name outside `alt`, `arpa`, `example`, `internal`, `invalid`, `local`, `localhost`, `onion` and `test` | Local suffixes allowed | Local suffixes allowed |
| Effective port | 443 by default, otherwise 1–65535 and encoded in the DID | 80 for HTTP and 443 for HTTPS by default, otherwise 1–65535 and encoded in the DID | Same as development |
| Canonical representation | Lowercase ASCII, DNS A-labels accepted. Canonical origin omits its default port. The exact DID is preserved, including an explicit `%3A443` if configured. | Same normalization and preservation, with `%3A80` also optional at HTTP port 80 | Same as development |

This matrix applies to static and dynamic publication. A local profile
reports strict transport or DNS-name policy departures as warnings. The
public-domain filter, lowercase DID hostname and uppercase port escape are
library restrictions. The filter is syntactic and does not establish that a
domain is public, registered or controlled by the publisher. Malformed
origins, IP literals and identifier mismatches fail in every profile.
Generic origin syntax still supports IPv4 and IPv6 for other resources.

`did:web:id.example.com%3A8443` resolves to
`https://id.example.com:8443/.well-known/did.json`. An explicit default
origin port routes identically to an omitted one. The two DID strings
`did:web:id.example.com` and `did:web:id.example.com%3A443` remain distinct
for exact comparisons. HTTP preview binds to the preview scheme's effective
port. A real did:web resolver still constructs an HTTPS URL.

## Configuration

Core and CLI static configuration accepts a required `id`, optional
`verificationMethod` and optional relationship lists. Set `mode` to
`static` or omit it. The CLI full template and its starter JSON Schema
derive the disabled entry from the Core definition. The starter schema
describes disabled entries.

For Symfony HTTP publication, use the same fields under `fields`.

```yaml
well_known:
  origin: 'https://id.example.com'
  endpoints:
    did.json:
      enabled: false
      mode: dynamic
      fields:
        id: 'did:web:id.example.com'
```

Each optional verification method contains `id` (the exact document DID
with a unique, nonempty unreserved fragment), `type` (`JsonWebKey2020`),
`controller` (the exact document DID), and `publicKeyJwk` (a public RSA,
EC or OKP key using the [Core JWK subset](discovery.md)). The optional
`authentication`, `assertionMethod`, `keyAgreement`,
`capabilityInvocation` and `capabilityDelegation` lists contain unique
absolute references to declared methods. Key lengths, cryptographic
suitability for a relationship, proof of possession, service entries,
external controllers, other verification suites, signed documents and
arbitrary extensions are outside this profile.

Local preview verifies publication and structure. An operator must check
public DNS and domain control, the deployed TLS identity and configuration,
the exact URL and HTTP headers through proxies and CDNs, and resolution by
the target DID client. Browser CORS, update or revocation propagation, and
live key and credential verification depend on the deployment and client.

## Related standards

[`atproto-did`](atproto-did.md), [`webfinger`](webfinger.md).

## Consumer identifier validation

The separate Wire reader requires absolute DID URLs for verification methods
and relationship references, while service IDs may be other absolute URIs.
Relative references are rejected in all validation profiles, following did:web.
See [identifier roles and versioned specification scope](../wire.md#did-url-identifier-roles).
The publisher retains its narrower local-method profile described above.

The Wire reader also rejects duplicate service IDs and conflicting method
definitions. Identical method definitions may be shared across collections;
references may be shared across relationships. See [uniqueness policy](../wire.md#did-definition-uniqueness).


For Wire document IDs, the [authority and local profile policy](../wire.md#didweb-authorities-and-local-profiles)
uses the same DNS-only authority and production hostname checks as the publisher.
The reader preserves host case and accepts either case of the `%3A` escape;
the publisher keeps its canonical lowercase host and uppercase escape rules.
Only the encoded port colon is decoded, never the hostname. Local names and
HTTP previews do not demonstrate production compliance or successful resolution.


Wire document IDs also enforce [safe path segments](../wire.md#didweb-path-segments)
in every profile: no empty or dot segments, encoded separators, malformed
escapes or nested percent encoding. Valid path identifiers remain reader-only;
the publisher continues to serve hostname-level IDs at `/.well-known/did.json`.
The reader preserves the encoded ID and does not resolve or fetch its URL.
