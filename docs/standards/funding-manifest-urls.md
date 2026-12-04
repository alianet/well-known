# Funding manifest URLs

Point funding tools to the manifests associated with a project or host. The well-known document lists the manifest URLs.

Path `/.well-known/funding-manifest-urls`. **Core level L2**. Static and dynamic publication is opt-in.

## Quick start

Keep the sample disabled in shared configuration. Replace its illustrative values before enabling a real deployment.

```json
{
  "endpoints": {
    "funding-manifest-urls": {
      "enabled": false,
      "mode": "static",
      "urls": [
        "https://funding.example.org/project-one/funding.json",
        "https://funding.example.org/project-two/funding.json"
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

$standard = Standard::Funding;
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

Supply one `url` or a list of `urls` pointing to public funding manifests.

## Development and testing

Use `http://localhost:8085` with the `development` or `testing` profile for local preview. Pass the same profile to each Core API in the workflow. See [publication profiles](../validation-profiles.md) for origin rules and diagnostics.

## Example document

Served as `text/plain`.

```text
https://funding.example.org/project-one/funding.json
https://funding.example.org/project-two/funding.json
```

## Specification and coverage

Core provides L2 publication of the cross-host provenance file at
`/.well-known/funding-manifest-urls`. Static and dynamic modes share a
validator and renderer. Enable the resource explicitly. Symfony also supports
external ownership, which produces neither a file nor a route. Core does not
offer a redirect mode for this endpoint.

The [FLOSS/Fund publisher specification](https://fundingjson.org/#wellknown)
describes the verification file alongside [manifest schema v1.1.0](https://fundingjson.org/schema/v1.1.0.json).
The file format has no separate version or publication date in that source.
[IANA](https://www.iana.org/assignments/well-known-uris/) registered the suffix
as provisional on 2025-04-02. Sources checked on 2026-12-02.

## Requirements

The levels below describe publisher requirements and permissions. The final
column also records choices made by Core.

| Level | Requirement | Core coverage |
| --- | --- | --- |
| MUST | The verification file contains the URL of the referencing funding manifest. | Publish one non-empty absolute manifest URL per line. The operator supplies the URL used by the verifier. Core preserves its exact spelling. |
| MAY | A file lists multiple referencing manifests. | Supply an ordered, non-empty `urls` list. Existing configurations may use the singular `url` field. Supply exactly one field. |
| MUST for cross-host verification | The schema describes `wellKnown` as required when the referenced page or repository is on a different hostname from the manifest. The field has a 250-character limit and a non-empty proof URL ends in `/.well-known/funding-manifest-urls`. | Core publishes the proof on the configured origin. The manifest field, its length, reciprocal references and provenance are checked outside Core. |
| SHOULD | For an entity or project web page, the proof URL uses the hostname being verified. For a repository, host the file within the repository. | Core serves the exact origin-root path. Repository hosting paths documented by the publisher are outside Core publication. |
| Unspecified | HTTP methods and status, MIME type, cache, CORS and redirect handling. | Dynamic publication returns 200 with `text/plain` and `Cache-Control: no-store` on GET and HEAD, an empty body on HEAD and 405 for unsupported methods. Core adds no CORS header or redirect. Symfony may append a charset to the media type. Configure the static server to serve the same bytes and media type. |
| Unspecified | Proof file newline convention and URL normalization. | Core writes a single LF after each URL, preserving order, case, explicit ports, path and query text, including percent escapes. It rejects user information, fragments, whitespace, and literal or percent-encoded control characters. |

## Publication origins

The publisher's `wellKnown` value explicitly identifies the proof URL. For
website publication, use the origin clients should contact followed by
`/.well-known/funding-manifest-urls`, with no query or fragment. The schema
allows a repository path prefix for a proof hosted in a repository.
[RFC 8615 §3](https://www.rfc-editor.org/rfc/rfc8615.html#section-3) defines
the well-known origin-root path convention for HTTP and HTTPS.

| Dimension | Publisher specification | Core policy for static and dynamic |
| --- | --- | --- |
| Scheme | The v1.1.0 `wellKnown` field allows HTTP and HTTPS. | Strict requires HTTPS as a library deployment policy. Development and testing accept HTTP with an `invalid_origin` warning. |
| Hostname type | The web proof identifies the hostname being verified. The schema does not impose a DNS-only authority syntax or explicitly ban IP literals. | Generic origin parsing accepts DNS names, including localhost and Docker names, plus IPv4 and bracketed IPv6. |
| Public domain | The ecosystem expects publicly crawlable manifests and proofs for live verification. The format does not define a DNS suffix or registration check. | All profiles check origin syntax locally. No DNS resolution, public-address, ownership or reachability check is performed. |
| Effective port | No fixed discovery port is specified. | Ports 1–65535 are accepted. Omitted ports use 80 for HTTP and 443 for HTTPS. An explicit default port routes to the same endpoint. A different effective port identifies a different origin. |
| Canonical representation | The manifest explicitly supplies the proof URL. No requirement to rewrite its authority or URL lines is specified. | Core's canonical origin representation lowercases the scheme and host, omits the default port and retains custom ports. Routing uses scheme, host and effective port. Manifest URL lines remain verbatim and are independent of routing identity. |

All profiles reject malformed origins. The origin rules apply only to Core
publication. Symfony validates configured origin syntax for external mode in
every profile and delegates the publication policy and delivery to the operator.
All three profiles require absolute HTTPS manifest URL lines with DNS-style
hostnames as a library policy. The development and testing
origin exception leaves those document rules in effect.

For example, a manifest describing `https://project.example.org:8443/about`
can set its `wellKnown` URL to
`https://project.example.org:8443/.well-known/funding-manifest-urls`.
The proof file lists the manifest URL, which can use a different host.
Publish the exact manifest URL the client expects, including
any explicit default port, path capitalization, percent escapes and query.

## Configuration

| Field | Type and constraints |
| --- | --- |
| `url` | One manifest URL string. Required when `urls` is absent. |
| `urls` | Non-empty list of manifest URL strings. Required when `url` is absent. |

For Symfony dynamic publication, set the endpoint mode to `dynamic` and put
`url` or `urls` inside `fields`. Use the real public manifest URLs before
enabling publication. The CLI open-source and full starter templates and
their schemas already include the disabled endpoint. Starter schemas describe
the disabled template. Core validates enabled document fields.

## Deployment verification

Local preview checks configuration, syntax, publication policy, routing and
response bytes. On the deployed endpoint, verify public DNS and reachability,
port and proxy routing, TLS trust and certificate identity, and the static
server's status, body and media type. Confirm the real client follows the
manifest's `wellKnown` reference and recognizes the exact published manifest
URL. Client redirect and cache behavior, repository-host delivery, manifest
schema validation, reciprocal linkage and authorization to solicit funding
require separate verification.

## Related standards

[`api-catalog`](api-catalog.md).
