# Digital Asset Links

Publish direct associations between a web origin and Android apps or other sites. Android App Links use statements to verify the app’s relationship to the host.

Path `/.well-known/assetlinks.json`. **Core level L2**. Static and dynamic publication is opt-in.

## Quick start

Keep the sample disabled in shared configuration. Replace its illustrative values before enabling a real deployment.

```json
{
  "endpoints": {
    "assetlinks.json": {
      "enabled": false,
      "mode": "static",
      "statements": [
        {
          "relation": [
            "delegate_permission/common.get_login_creds"
          ],
          "target": {
            "namespace": "web",
            "site": "https://login.example.com"
          }
        }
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

$standard = Standard::AssetLinks;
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

Set `statements` to direct statements with a `relation` list and a `target`. A `web` target uses `site`. An `android_app` target uses `package_name` and `sha256_cert_fingerprints`.

## Development and testing

Use `http://localhost:8085` with the `development` or `testing` profile for local preview. Pass the same profile to each Core API in the workflow. See [publication profiles](../validation-profiles.md) for origin rules and diagnostics.

## Example document

Served as `application/json`.

```json
[{"relation":["delegate_permission/common.get_login_creds"],"target":{"namespace":"web","site":"https://login.example.com"}}]
```

## Specification and coverage

Core provides L2 validation and rendering of direct Android and web target
statements. Static and dynamic publication are opt-in. The endpoint is
`/.well-known/assetlinks.json` on each configured source origin. It has no
path or query parameters and offers no redirect mode.

Sources reviewed December 1, 2026:

- [IANA Well-Known URIs](https://www.iana.org/assignments/well-known-uris/well-known-uris.xhtml),
  permanent registration dated September 28, 2015. The registered
  [identifier specification](https://github.com/google/digitalassetlinks/blob/master/well-known/specification.md)
  and its [protocol details](https://github.com/google/digitalassetlinks/blob/master/well-known/details.md)
  are unversioned documents in Google's archived repository.
- Google Digital Asset Links v1 [Statement List Syntax](https://developers.google.com/digital-asset-links/v1/statements)
  and [Creating a Statement List](https://developers.google.com/digital-asset-links/v1/create-statement),
  updated September 9 and August 28, 2025, respectively. The syntax guide governs the authoring shape,
  including its non-empty list requirement and default-port omission for web targets.
- [Android App Links publishing and Dynamic App Links](https://developer.android.com/training/app-links/configure-assetlinks),
  living Android documentation updated November 19, 2026. The Android HTTPS rule applies to the source
  even though the broader Digital Asset Links protocol also describes HTTP sources.

| Requirement | Coverage |
| --- | --- |
| MUST publish one statement list at the origin's exact well-known path. Android App Links requires HTTPS on each relevant host. | Strict mode requires an HTTPS DNS origin with a dotted hostname. Development and testing accept syntactically valid local HTTP(S) origins with a warning when strict policy fails. TLS trust, public reachability and correspondence with the app manifest are deployment checks. |
| MUST return HTTP 200 on retrieval, with `application/json` and no redirects. | Dynamic GET and HEAD return 200. HEAD carries no body. Other methods return 405 with `Allow: GET, HEAD`. Static hosting must provide the public status, MIME and direct retrieval. Tests compare static and HTTP bodies and MIME, and cover exact routing and origin isolation. |
| MUST encode a JSON array of statements. Direct statements require a non-empty relation list and a target object. | Core validates and renders both target types. Relation details accept lowercase letters, digits, underscores and periods. A consumer determines which relations it recognizes. |
| MUST identify Android apps by application ID and SHA-256 signing certificate fingerprints. | Core checks the application ID and non-empty list of colon-separated 32-byte fingerprints and emits uppercase hex. Multiple fingerprints are accepted. Fixtures cover malformed values and canonical output. Use the installed app's signing certificate, including the Play App Signing certificate where applicable. |
| MUST identify web targets by a fully qualified HTTP(S) origin and omit the scheme's default port. | Core accepts non-default ports. It rejects IP literals, credentials, paths, queries, fragments and explicit default ports in target sites in every profile. |
| SHOULD scope custom relation details to avoid collisions. | Authoring guidance. Use a domain-qualified detail for custom relations. |
| MAY use includes and relation extensions, including Android Dynamic App Links. | Outside this direct-statement profile. Configuration rejects these fields. Core performs no remote lookups or include traversal. |
| Cache and CORS. | No fixed cache lifetime or CORS header is required by the cited publishing guides. Dynamic publishing sends `Cache-Control: no-store` and adds no CORS header. Static hosting controls these headers. |

## Configuration

In the CLI or Core static configuration, place `statements` directly under
`endpoints.assetlinks.json`. Enable the endpoint explicitly when the
statements are ready for public release. The generated CLI template and its
schema cover the disabled scaffold. Core validates the enabled fields.

For an Android target, use `namespace: android_app`, `package_name` and
`sha256_cert_fingerprints` instead of the web target's fields. Supply only
public fingerprints. For Symfony dynamic publication, set `mode: dynamic`
and put `statements` under `fields`. Both publication modes use the same
renderer. Verification of actual signing identities, domain ownership and
client behavior belongs to the deployment.

## Related standards

[`apple-app-site-association`](apple-app-site-association.md).
