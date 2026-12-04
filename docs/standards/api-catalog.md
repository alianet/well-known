# API catalog

Publish machine-readable links to your API resources. Clients can follow the catalog’s Linkset to discover information about available APIs.

Path `/.well-known/api-catalog`. **Core level L2**. Static and dynamic publication is opt-in.

## Quick start

Keep the sample disabled in shared configuration. Replace its illustrative values before enabling a real deployment.

```json
{
  "endpoints": {
    "api-catalog": {
      "enabled": false,
      "mode": "static",
      "anchor": "https://example.com/.well-known/api-catalog",
      "urls": [
        "https://developer.example.com/orders",
        "https://partner.example.net/shipments"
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

$standard = Standard::ApiCatalog;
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

Set `anchor` to the public catalog URL and `urls` to public API catalog item URLs. Use the [static hosting instructions](#static-hosting) to publish it over HTTPS.

## Development and testing

Use `http://localhost:8085` with the `development` or `testing` profile for local preview. Set `anchor` to `http://localhost:8085/.well-known/api-catalog` and keep the catalog item URLs HTTPS. Pass the same profile to each Core API in the workflow. See [publication profiles](../validation-profiles.md) for origin rules and diagnostics.

## Example document

Served as `application/linkset+json; profile="https://www.rfc-editor.org/info/rfc9727"`.

```json
{"linkset":[{"anchor":"https://example.com/.well-known/api-catalog","item":[{"href":"https://developer.example.com/orders"},{"href":"https://partner.example.net/shipments"}]}]}
```

## Specification and coverage

[IANA registers `api-catalog` as permanent](https://www.iana.org/assignments/well-known-uris/).
[RFC 9727](https://www.rfc-editor.org/rfc/rfc9727.html) is the June 2025
IETF Proposed Standard. It uses the JSON Linkset format defined by
[RFC 9264 §4.2](https://www.rfc-editor.org/rfc/rfc9264.html#section-4.2).
[RFC Editor erratum 9009](https://errata.rfc-editor.org/eid9009/) concerns
the shape of nested catalog links in §5.1. The bookmark profile already
encodes each relation as an array of target objects.

Core supports L2 publication of Appendix A.2 bookmarks. Static publication
produces a file and its media type. Dynamic publication serves the same
bytes with a fixed route and response headers. Enable either explicitly.

| Requirement | Profile behavior |
| --- | --- |
| MUST use `/.well-known/api-catalog` (§§2, 6.1) | Exact path on the configured HTTPS origin. The `anchor` uses the publication origin and exact path. Equivalent default-port spellings match, and the original anchor is emitted in the body and Link header. |
| SHALL resolve HTTPS GET to a catalog (§2) | GET returns 200 with the JSON Linkset. No request parameter is required. The dynamic profile ignores query parameters. |
| SHALL include an `api-catalog` Link on HEAD (§§2–3) | Dynamic GET and HEAD advertise the configured catalog URL with `rel="api-catalog"`. HEAD has an empty body. Generated Apache and Nginx snippets supply the same Link on HTTPS GET and HEAD. |
| MUST include API hyperlinks and serve a JSON Linkset (§§4.1–4.2, 6.2) | The `linkset` array contains a context with an absolute `anchor` and an `item` array of one or more objects with absolute HTTPS `href` values. Links may point to other domains. |
| SHOULD send the RFC 9727 profile (§4.2) | The media type is `application/linkset+json; profile="https://www.rfc-editor.org/info/rfc9727"`. |
| SHOULD provide useful API metadata (§4.1) | Publish descriptions, usage policies and other metadata at the linked endpoint URLs. Inline metadata is outside this profile. |
| MAY offer alternate representations or nested catalogs (§§4.2–4.3) | The profile emits one representation. Content negotiation and nested catalogs are outside its scope. |
| RECOMMENDED multidomain discovery and canonical redirects (§5.1) | Configure additional HTTPS origins and any canonical redirects in the serving infrastructure. The Core route serves its local catalog directly. |
| SHOULD use TLS, protect sensitive metadata and restrict write access (§8) | TLS, access controls, publisher review and rate limits are deployment responsibilities. Dynamic serving allows GET and HEAD, returns 405 with `Allow: GET, HEAD` for other methods, uses `Cache-Control: no-store`, and emits no CORS headers. RFC 9727 sets no fixed cache lifetime or public CORS policy. |

## Configuration

Use the [quick start](#quick-start) fields under the Core or CLI `endpoints` map. In Symfony, put
`anchor` and `urls` under the endpoint's `fields` key, with `mode: dynamic`
for HTTP publishing. The CLI's `api` profile and disabled-template schema
already include the endpoint.

Replace the example URLs before enabling publication. Use a trusted origin.
Strict publication requires HTTPS. Catalog item URLs must be HTTPS and free
of user information, fragments and control characters. Core
checks syntax without retrieving targets. Publish only public links
without credentials or sensitive query parameters.

## Static hosting

Include the CLI's `server-config apache` or `server-config nginx` output
in the configured HTTPS virtual host. The snippet sets the catalog media
type, `Cache-Control: no-store`, and the same Link as Core on successful
GET and HEAD.

```http
Link: <https://example.com/.well-known/api-catalog>; rel="api-catalog"
```

The target preserves the configured `anchor`, including an explicit port.
For other hosting setups, configure these headers on the catalog route.
Verify the deployed HTTPS endpoint with GET and HEAD and check that HEAD
has an empty body.

## Related standards

[`agent-card.json`](agent-card.json.md).
