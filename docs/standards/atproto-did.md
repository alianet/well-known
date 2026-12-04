# AT Protocol handle discovery

Publish the DID associated with an AT Protocol handle over HTTPS. Clients use this mapping during handle resolution.

Path `/.well-known/atproto-did`. **Core level L2**. Static and dynamic publication is opt-in.

## Quick start

Keep the sample disabled in shared configuration. Replace its illustrative values before enabling a real deployment.

```json
{
  "endpoints": {
    "atproto-did": {
      "enabled": false,
      "mode": "static",
      "did": "did:web:identity.example.net"
    }
  }
}
```

Pass the document fields without `enabled` or `mode` as `$fields` in the PHP example. For static files, pass the whole configuration array to the [static publication API](../static-publishing.md).

```php
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Endpoint;

$standard = Standard::Atproto;
$origin = 'https://handle.example.com';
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

Set `did` to a supported did:plc or hostname-level did:web identifier.

## Development and testing

Use `http://localhost:8085` with the `development` or `testing` profile for local preview. Pass the same profile to each Core API in the workflow. See [publication profiles](../validation-profiles.md) for origin rules and diagnostics.

## Example document

Served as `text/plain`.

```text
did:web:identity.example.net
```

The renderer emits this body without a trailing newline.

## Specification and coverage

`atproto-did` is an L2 publication profile for the AT Protocol HTTPS handle
method. It supports static files and dynamic HTTP and is disabled by default.
The suffix is tracked as a vendor extension because it had no entry in the
IANA Well-Known URIs registry when checked on 2026-12-01.

## Specifications

- [AT Protocol Handle](https://atproto.com/specs/handle#https-well-known-method)
  and [AT Protocol DID](https://atproto.com/specs/did#didweb-in-at-protocol) are
  living protocol specifications without numbered editions. Reviewed on 2026-12-01.
- [DID PLC Method Specification](https://web.plc.directory/spec/v0.1/did-plc),
  v0.3.0, December 2025, defines the PLC identifier.
- [IANA Well-Known URIs registry](https://www.iana.org/assignments/well-known-uris)
  records suffix registrations.

## Requirements

| Requirement | Level | Publication behavior or deployment responsibility |
| --- | --- | --- |
| Retrieve `/.well-known/atproto-did` at the handle domain using GET over secure HTTPS on port 443 in production. | Required | The static plan and HTTP resolver use the exact path and configured origin. Strict publication checks the scheme, effective port and domain syntax and excludes reserved handle TLDs. The operator supplies control of the handle domain, public DNS and valid TLS. |
| Return a success status, `text/plain` and a single unwrapped DID. | Required | Dynamic GET returns 200 with the media type. Set the same media type and a success response in static hosting. HEAD returns the same headers and an empty body. The endpoint takes no query parameters. |
| Apply the AT Protocol method restrictions. | Required | Accepts lowercase, 24-character base32 PLC identifiers and lowercase hostname-level `did:web` identifiers. Rejects path-based DIDs, unsupported methods, query and fragment suffixes, and disallowed TLDs. The DID hostname may differ from the handle hostname. |
| Confirm the handle and DID bidirectionally. | Required for resolution | The operator configures the DID document's matching `at://` alias. DID resolution and reverse binding checks are outside the publication profile. |
| Avoid surrounding whitespace on the response. | SHOULD | Both modes preserve the validated DID exactly, without a trailing newline. Resolver-side whitespace trimming is outside the profile. |
| Prefer DNS TXT for individual handle configuration and support both resolution methods in resolvers. | SHOULD | DNS TXT publication, lookup, fallback and precedence are outside the profile. |
| Use HTTP for local development and testing. | MAY | Explicit `development` or `testing` relaxes the publication origin policy with a warning. A syntactically valid local origin may use localhost, Docker service names, IP literals or a nonstandard port. Localhost DIDs, including an optional percent-encoded port, and `.test` DIDs also require one of these profiles. |
| Follow a bounded number of redirects in a resolver. | MAY | Core publishes the DID directly. Redirect handling in clients or external infrastructure is outside this profile. |

The specification gives caching advice to resolvers. Dynamic publication uses
`Cache-Control: no-store` and adds no CORS header. Static hosting controls its
own cache and CORS headers. Origin and document checks run offline. They
establish publication eligibility under the selected profile. Public
reachability, TLS, DID existence and identity control require deployment
verification. A syntactically valid local DID produces an `invalid_did`
publication error in strict mode and a warning in development and testing,
even when the handle origin passes strict policy.

## Configuration

Core PHP configuration or the equivalent CLI JSON/YAML uses one field, `did`.
Supply the actual public identifier for the account before enabling publication.

The CLI federation template includes this endpoint disabled. Its generated
JSON Schema describes that disabled template. Symfony dynamic publication
uses `mode: dynamic` and places `did` under the endpoint's `fields` map:

```yaml
well_known:
  origin: https://handle.example.com
  endpoints:
    atproto-did:
      enabled: false
      mode: dynamic
      fields:
        did: did:web:identity.example.net
```

## Related standards

[`did.json`](did.json.md).
