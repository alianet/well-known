# Microsoft Entra publisher domain association

Associate Entra application client IDs with a publisher domain. The Microsoft verification workflow fetches this document from the configured domain.

Path `/.well-known/microsoft-identity-association.json`. **Core level L2**. Static and dynamic publication is opt-in.

## Quick start

Keep the sample disabled in shared configuration. Replace its illustrative values before enabling a real deployment.

```json
{
  "endpoints": {
    "microsoft-identity-association.json": {
      "enabled": false,
      "mode": "static",
      "associatedApplications": [
        {
          "applicationId": "00000000-0000-4000-8000-000000000001"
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

$standard = Standard::Microsoft;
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

Set `associatedApplications` to a non-empty list of objects with UUID-shaped `applicationId` client identifiers.

## Development and testing

Use `http://localhost:8085` with the `development` or `testing` profile for local preview. Pass the same profile to each Core API in the workflow. See [publication profiles](../validation-profiles.md) for origin rules and diagnostics.

## Example document

Served as `application/json`.

```json
{"associatedApplications":[{"applicationId":"00000000-0000-4000-8000-000000000001"}]}
```

## Specification and coverage

Core supports L2 structured authoring and rendering for
`/.well-known/microsoft-identity-association.json`. The authoritative source
is the living Microsoft Learn publisher-domain guide, last updated
2025-04-25 and checked on 2026-12-02. It has no separate protocol version.
The suffix is a vendor extension absent from the IANA Well-Known URIs
registry as checked on the same date.
[Microsoft Learn](https://learn.microsoft.com/en-us/entra/identity-platform/howto-configure-publisher-domain#verify-a-new-domain-for-your-app)
[IANA registry](https://www.iana.org/assignments/well-known-uris/)

## Requirements and implementation

The levels below describe the documented verification workflow and Core's
implementation choices. Microsoft does not publish an RFC-style conformance
matrix for this file.

| Level | Requirement | Implementation or verification |
| --- | --- | --- |
| MUST | Host the file at the fixed HTTPS discovery URL for the publisher domain entered in Entra. | Static and dynamic modes share the origin policy below. The operator checks that the enrolled domain matches the deployed hostname. |
| MUST | Serve UTF-8 JSON with an `associatedApplications` array of objects containing the application (client) IDs. Include all relevant IDs for the applications being verified. | Core requires a non-empty list of objects with UUID-shaped `applicationId` strings. It rejects unknown fields and preserves each ID's exact spelling and list order. It cannot verify that an ID identifies the intended app in Entra. |
| MUST | Use a supported content type for delivery. | Core emits `application/json`. Microsoft also lists `application/json; charset=utf-8`. Static hosting must supply the media type. |
| SHOULD | Serve the proof directly at the documented URL. | Dynamic publication returns 200 on GET and HEAD and 405 for unsupported methods. Core supplies `Cache-Control: no-store`, no CORS headers and no redirects. Microsoft does not specify method negotiation, CORS, caching or redirect handling in this guide. Query strings do not select a different document. |
| MAY | Publish multiple application IDs and remove the file after successful verification. | Core renders all configured IDs. The operator manages when to disable or remove the proof. |

## Publication origins

Microsoft documents `https://<publisher-domain>/.well-known/microsoft-identity-association.json`.

| Component | Microsoft discovery | Core strict publication policy |
| --- | --- | --- |
| Scheme | HTTPS | HTTPS |
| Hostname type | The configured publisher domain | A qualified DNS hostname. Single-label hosts and IPv4 and IPv6 literals fail strict publication. |
| Public domain | The verification service must be able to retrieve the proof at the configured domain. | The offline name check excludes suffixes `alt`, `arpa`, `example`, `internal`, `invalid`, `local`, `localhost`, `onion` and `test`. It performs no DNS lookup or domain ownership check. |
| Effective port | The documented HTTPS URI has no explicit port, so it uses 443. The guide does not promise custom-port discovery. | Effective port 443, including explicit `:443`. |
| Canonical representation | The guide shows a hostname-based URL with the fixed, case-sensitive path and no query or fragment. | Core lowercases the scheme and hostname and omits the scheme's default port in the canonical origin. Routing keys include the effective port. This does not change application IDs or the discovery path. |

Strict mode applies these offline deployment restrictions to static and
dynamic publication. Development and testing accept syntactically valid
HTTP and HTTPS origins, including local DNS, IP literals and custom ports,
with an `invalid_origin` warning when the strict policy would reject the
origin. All profiles reject malformed origins and validate the same document
structure. Requests on another scheme, hostname or effective port cannot
resolve the configured document.

## Configuration

To enable publication, supply `associatedApplications` as a list of
objects with `applicationId` set to the actual Entra application client ID.

For Symfony dynamic publication, set `mode: dynamic` and pass
`associatedApplications` under `fields`. Symfony also recognizes
`mode: external` for ownership by another server. External ownership
registers no local file or route and applies generic origin syntax validation.
Core does not offer redirect mode for this endpoint.

Local preview verifies the generated document, origin policy, exact route
and response bytes. Live verification requires Entra's actual retrieval and
application ID matching in the intended tenant. Public DNS and reachability,
TLS hostname and certificate chain validation, reverse proxy and web server
routing, and deployed status, media type, cache and redirect behavior
require deployment checks. Publisher verification and its consent badge
are separate from hosting this proof.

## Related standards

[`apple-developer-merchantid-domain-association`](apple-developer-merchantid-domain-association.md), [`apple-developer-merchantid-domain-association.txt`](apple-developer-merchantid-domain-association.txt.md).
