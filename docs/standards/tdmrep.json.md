# TDM Reservation Protocol origin file

Publish text and data mining reservations for content paths on an origin. Ordered rules let you apply a common policy to groups of resources.

Path `/.well-known/tdmrep.json`. **Core level L2**. Static and dynamic publication is opt-in.

## Quick start

Keep the sample disabled in shared configuration. Replace its illustrative values before enabling a real deployment.

```json
{
  "endpoints": {
    "tdmrep.json": {
      "enabled": false,
      "mode": "static",
      "rules": [
        {
          "location": "/archive/*.jpg$",
          "tdm-reservation": 1,
          "tdm-policy": "https://policy.example.org/tdm"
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

$standard = Standard::TdmRep;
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

Set `rules` to an ordered list. Each rule has `location` and an integer `tdm-reservation` of 0 or 1. `tdm-policy` is an optional policy URL.

## Development and testing

Use `http://localhost:8085` with the `development` or `testing` profile for local preview. This resource accepts HTTP even in strict mode. Pass the same profile to each Core API in the workflow. See [publication profiles](../validation-profiles.md) for origin rules and diagnostics.

## Example document

Served as `application/json`.

```json
[{"location":"/archive/*.jpg$","tdm-reservation":1,"tdm-policy":"https://policy.example.org/tdm"}]
```

## Specification and coverage

Core supports **L2 static and dynamic publication** of the TDM Reservation
Protocol version 3 origin file at `/.well-known/tdmrep.json`. The provisional
IANA registration points to the 10 May 2024 Final Community Group Report.
The Community Group's 3 September 2026 repository edition retains the same
origin-file publishing rules. The Community Group report is outside the W3C
Standards Track. Sources checked 2 December 2026.
[IANA registry](https://www.iana.org/assignments/well-known-uris/),
[registered W3C report](https://www.w3.org/2022/tdmrep/),
[Community Group repository edition](https://w3c-cg.github.io/tdm-reservation-protocol/spec/).

| Level | Requirement | Core support |
| --- | --- | --- |
| MUST, §6.1 | Place the file at the origin's exact well-known path. A valid GET must lead to a successful machine-readable representation, directly or through redirects. | Static generation writes the exact path. Dynamic publication returns 200 with UTF-8 `application/json`. Core supports direct publication. |
| Required shape, §§5–6.1 | Publish an ordered JSON array of rule objects with a `location` and a numeric `tdm-reservation` of 0 or 1. | Core validates the structure and preserves rule order, including empty arrays. |
| Optional, §§5.1–5.2 | A rule may supply a `tdm-policy` URL. Agents may use it when the reservation is 1 and should skip processing it when the reservation is 0. | Core preserves the URL for either value and performs syntax validation only. |
| MUST / SHOULD, §§6.1–6.1.1 | Agents apply the first matching rule, interpret wildcard and end-marker syntax, and apply the report's percent-encoding and case rules. | Core preserves path spelling, case, escapes, and ordering. The agent performs matching and precedence. |
| MUST / SHOULD, §6.7 | Agents check the origin file before scraping and apply the precedence rules for other signals. Rightsholders should choose one declaration technique. | Agent behavior and other declaration techniques are outside this publisher's scope. |

The file uses a fixed path and defines no query selectors. Dynamic
publication also supports HEAD with an empty body and returns 405 for other
methods. Core uses `Cache-Control: no-store` and supplies no CORS headers.
The file specification leaves these server response details unspecified.
The agent's internal caching behavior is separate. Static hosting must
configure its own status, media type and headers.

## Publication origins

Discovery uses the origin of the content being mined, followed by
`/.well-known/tdmrep.json`. See [TDMRep §6.1](https://www.w3.org/community/reports/tdmrep/CG-FINAL-tdmrep-20240510/#sec-tdm-file)
and [RFC 8615 §3](https://www.rfc-editor.org/rfc/rfc8615.html#section-3).

| Component | Discovery rule | Core publication policy |
| --- | --- | --- |
| Scheme | Inherit HTTP or HTTPS from the content's web origin. | All three profiles accept both. |
| Host type | Inherit the content host. The report adds no host-type restriction. | Accept syntactically valid ASCII DNS names, IPv4 and bracketed IPv6. |
| Public domain | The report adds no public DNS or registrable domain requirement. | Accept qualified and local DNS names, including localhost and Docker service names. |
| Effective port | Inherit the content origin's port. HTTP defaults to 80 and HTTPS to 443. | Accept ports 1–65535. Explicit and omitted default ports identify the same origin. |
| Canonical representation | The file contains no origin or canonical discovery URL field. | Routing uses lowercase scheme and host plus the effective port. `Origin::canonical()` omits default ports. Path matching is exact. Rule patterns and policy URLs retain their original spelling. |

Generic origin validation excludes credentials, trailing slashes, paths,
queries, fragments and malformed host or port spellings in every profile.
Core restricts `location` to an ASCII, root-relative path pattern with
percent-encoding for other characters, `*` wildcards and an optional final
`$` marker. It rejects authority-like patterns, queries, fragments and
control characters, including percent-encoded ASCII controls. It restricts
policy URLs to absolute HTTP(S) URLs without credentials, using the same
authority syntax. A policy URL can have a different origin and may contain
a query or fragment. Core accepts only the three documented rule fields and
applies its 256 KiB discovery document limit. These are library rules
applied uniformly across profiles.

## Configuration

The CLI full starter and starter schema include a disabled entry. Keep
publication disabled until you have chosen the rules for the content origin.
For static configuration, `rules` is a list of maps. Each map must contain
a string `location` and integer `tdm-reservation` and can contain a string
`tdm-policy`.

For Symfony dynamic publication, use `mode: dynamic` and put `rules` under
`fields`. Escape literal percent signs as `%%` in Symfony container
configuration so percent-encoded patterns and URLs are passed to Core verbatim.
Symfony can also declare external ownership, which leaves
publication to the configured web server or other owner. Managed redirect
mode is unavailable.

## Deployment verification

Local preview checks configuration, rule serialization, origin-scoped
routing and static/HTTP byte parity. Live checks cover whether a TDM agent
can discover the file from the actual content origin, follow any deployed
redirects, apply pattern and signal precedence consistently, and reach a
referenced policy. Public DNS and routability, HTTPS certificate trust and
hostname coverage, trusted proxy behavior, static web server MIME mapping,
production status and cache behavior depend on the deployment. Policy
retrieval, ODRL or JSON-LD validation, and declarations in HTTP headers,
HTML, EPUB and PDF are outside Core's origin-file publisher.

## Related standards

[`security.txt`](security.txt.md), [`gpc.json`](gpc.json.md).
