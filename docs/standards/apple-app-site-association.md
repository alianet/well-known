# apple-app-site-association

Associate an Apple app with website content and other supported domain services. Universal Links use these rules to decide which URLs to open in the app.

Path `/.well-known/apple-app-site-association`. **Core level L2**. Static and dynamic publication is opt-in.

## Quick start

Keep the sample disabled in shared configuration. Replace its illustrative values before enabling a real deployment.

```json
{
  "endpoints": {
    "apple-app-site-association": {
      "enabled": false,
      "mode": "static",
      "applinks": {
        "details": [
          {
            "appIDs": [
              "ABCDE12345.com.example.app"
            ],
            "components": [
              {
                "/": "/help/website/*",
                "exclude": true
              },
              {
                "/": "/help/*",
                "?": {
                  "article": "?*"
                }
              }
            ]
          }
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

$standard = Standard::AppleAssociation;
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

Use `applinks.details` for Universal Links, with `appID` or `appIDs` and supported `components` rules. `webcredentials.apps` and `appclips.apps` are optional services.

## Development and testing

Use `http://localhost:8085` with the `development` or `testing` profile for local preview. Pass the same profile to each Core API in the workflow. See [publication profiles](../validation-profiles.md) for origin rules and diagnostics.

## Example document

Served as `application/json`.

```json
{"applinks":{"details":[{"appIDs":["ABCDE12345.com.example.app"],"components":[{"/":"/help/website/*","exclude":true},{"/":"/help/*","?":{"article":"?*"}}]}]}}
```

## Specification and coverage

Limited L2 authoring for unsigned Apple Associated Domains JSON, available for
static generation and dynamic document serving. The endpoint is disabled by
default. External hosting can be managed separately. Redirect mode is
unsupported for this resource. The suffix is an Apple vendor extension.
[IANA Well-Known URIs](https://www.iana.org/assignments/well-known-uris/)

Apple's Xcode and Bundle Resources documentation is current, unversioned
vendor documentation. Reviewed 2026-12-01 alongside TN3155 (last listed
revision 2025-05-15) and the archived Handoff size and MIME guidance.
[Supporting Associated Domains](https://developer.apple.com/documentation/xcode/supporting-associated-domains)
[TN3155](https://developer.apple.com/documentation/technotes/tn3155-debugging-universal-links)
[Handoff Programming Guide](https://developer.apple.com/library/archive/documentation/UserExperience/Conceptual/Handoff/AdoptingHandoff/AdoptingHandoff.html)

| Level | Requirement | Coverage |
| --- | --- | --- |
| MUST | Serve the extensionless file at `https://<domain>/.well-known/apple-app-site-association` with a valid certificate and no redirect. Serve each explicitly associated host and make it publicly reachable for Apple's CDN, including arbitrary user agents. | Static generation and dynamic GET use the exact path and share the same bytes. Dynamic GET returns 200. Tests cover tenant isolation, exact path and absence of Location. TLS, CDN access and static server behavior are deployment responsibilities. |
| MUST | Use service-specific JSON and app identifiers consisting of an application identifier prefix and bundle identifier. | Golden fixtures cover modern `applinks.details` and the `apps` lists for `webcredentials` and `appclips`. Validation enforces the profile's ten-character alphanumeric prefix and dotted bundle identifier. Use the actual signed application's identifier, which Core cannot verify. |
| MUST | Keep the uncompressed file within Apple's documented 128 KB limit for applicable clients. | Core caps rendered output at 131,072 bytes including the trailing newline. Oversized output is rejected. |
| MUST | Configure matching Associated Domains entitlements in the app. | Verify entitlements and test on Apple devices during deployment. |
| SHOULD | Use the modern components format for new Universal Links configurations and keep its rules separate from legacy paths. | The profile supports one of `appID` or `appIDs` with ordered `components`. Legacy paths are outside the profile. |
| MAY | Use path, query and fragment matchers, exclusion, comments, pattern flags and defaults. | The validator accepts query strings and string-valued query dictionaries, checks boolean flags and preserves first-match order. Defaults are preserved at the domain and app-details levels. Golden fixtures exercise both query forms and the optional fields. [Details](https://developer.apple.com/documentation/bundleresources/applinks/details-swift.dictionary) [Components](https://developer.apple.com/documentation/bundleresources/applinks/details-swift.dictionary/components-swift.dictionary) [Defaults](https://developer.apple.com/documentation/bundleresources/applinks/defaults-swift.dictionary) |

Dynamic publication uses GET and HEAD with no required request parameters.
Incoming query strings do not affect the payload. HEAD returns the GET
headers with an empty body. Other methods receive 405 with `Allow: GET, HEAD`.
Core serves `application/json` with `Cache-Control: no-store` and no CORS
headers as local HTTP policy. Apple's CDN has its own refresh behavior.
Configure the exact static location to serve `application/json` over HTTPS
without redirection or authentication.

## Configuration example

The [quick start](#quick-start) uses illustrative identifiers. Supply the
real app identifier and URL rules before enabling it.

For dynamic publication, pass the document to
`Endpoint::discovery($document, $origin)` and register it for that origin.
In Symfony, configure the same document fields under `fields` on an
explicitly enabled host endpoint with `mode: dynamic`.

## Local development

Core defaults to `ValidationProfile::Strict`. For a test with a trusted
local origin, pass `ValidationProfile::Development` as the `profile`
argument to `PublicationPlan::fromConfiguration()` or
`Endpoint::discovery()`. Register the origin explicitly in the resolver. Requests match the scheme,
host and effective port. The development profile supports HTTP,
localhost, IPv4, bracketed IPv6, DNS names used by Docker services, and
custom ports. Credentials, paths, query strings and fragments are
rejected in the origin. Document validation, the exact path and tenant
isolation apply in both profiles.

CLI publication accepts `--validation-profile=development`. Symfony accepts
`validation_profile: development` under `when@dev`. See
[validation profiles](../validation-profiles.md). A successful local test verifies the
library's output. Apple association still depends on the production
HTTPS host, the app entitlement and Apple's retrieval and matching.

## Profile limits

The profile requires nonempty lists and at least one explicit URL pattern
in each component. Patterns use nonempty UTF-8 strings without control
characters. Query dictionaries use nonempty string keys and values. For
intentional match-all rules, set an explicit wildcard. Legacy `applinks.paths`,
root-path fallback, `activitycontinuation`, signed CMS files and runtime
matcher evaluation are outside the profile. Check URL matching and app
association with Apple's `swcutil` and on representative devices.

## Related standards

[`assetlinks.json`](assetlinks.json.md).
