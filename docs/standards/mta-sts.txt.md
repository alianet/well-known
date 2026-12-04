# mta-sts.txt

Advertise an SMTP transport security policy for a mail domain. Sending systems use the policy to identify acceptable mail exchangers and TLS handling.

Path `/.well-known/mta-sts.txt`. **Core level L2**. Static and dynamic publication is opt-in.

## Quick start

Keep the sample disabled in shared configuration. Replace its illustrative values before enabling a real deployment.

```json
{
  "endpoints": {
    "mta-sts.txt": {
      "enabled": false,
      "mode": "static",
      "policy_mode": "testing",
      "max_age": 86400,
      "mx": [
        "mx1.example.com",
        "*.mx.example.com"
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

$standard = Standard::MtaSts;
$origin = 'https://mta-sts.example.com';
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

Set `policy_mode` to the STSv1 policy mode, `max_age` to the cache lifetime in seconds and `mx` to the accepted mail hosts or wildcard patterns when required by the mode.

## Development and testing

Use `http://localhost:8085` with the `development` or `testing` profile for local preview. Pass the same profile to each Core API in the workflow. See [publication profiles](../validation-profiles.md) for origin rules and diagnostics.

## Example document

Served as `text/plain; charset=us-ascii`. The rendered file uses CRLF line endings.

```text
version: STSv1
mode: testing
mx: mx1.example.com
mx: *.mx.example.com
max_age: 86400
```

## Specification and coverage

Core provides L2 publication of STSv1 policy bodies through static files and
dynamic HTTP. Publication is disabled by default. Symfony also supports external
ownership. Redirect mode is unavailable.

The IETF published RFC 8461 as a Proposed Standard in September 2018. IANA lists
the suffix as permanent. The RFC Editor lists four reported errata. Reports
6253 and 7282 concern line endings and the age grammar. The existing CRLF
renderer and numeric upper bound satisfy the applicable requirements. Reports
6285 and 6525 concern the DNS TXT grammar and SMTP certificate validation.
[RFC 8461](https://www.rfc-editor.org/info/rfc8461/) ·
[IANA registration](https://www.iana.org/assignments/well-known-uris/) ·
[RFC Editor errata](https://errata.rfc-editor.org/search/?rfc_number=8461)

## Publication origins

| Component | Discovery and local handling |
| --- | --- |
| Scheme | HTTPS. |
| Hostname type | The DNS policy host is formed by prepending the exact label `mta-sts` to the policy domain. For `example.com`, the policy host is `mta-sts.example.com`. IP literals are unsuitable for production discovery. |
| Public domain | The policy host must be reachable and authenticatable by the sending MTAs that use it. As a stricter offline library rule, strict requires a policy domain of at least two DNS labels and excludes the suffixes `alt`, `arpa`, `example`, `internal`, `invalid`, `local`, `localhost`, `onion` and `test`. This is a syntactic screen. The configured host must correspond to the actual recipient policy domain at deployment. |
| Effective port | 443, implied by the RFC's HTTPS URL. The discovery algorithm provides no custom-port option. Core accepts an explicit `:443` as the same origin. |
| Canonical representation | `https://mta-sts.example.com/.well-known/mta-sts.txt`. Core canonicalizes the scheme and DNS host to lowercase and omits the default port. The path is fixed and case-sensitive, with no discovery query parameters. The policy body has no origin identifier. MX entries retain their configured spelling and order. |

[RFC 8461 §§3.2–3.4](https://www.rfc-editor.org/rfc/rfc8461.html#section-3.2) ·
[RFC 9110 §§4.2.2–4.2.3](https://www.rfc-editor.org/rfc/rfc9110.html#section-4.2.2)

| Publication mode | Strict | Development | Testing |
| --- | --- | --- | --- |
| Static and dynamic | HTTPS, effective port 443, production-style policy host | Valid HTTP(S) preview origins, with `invalid_origin` warning when outside strict policy | Same as development |
| Symfony external | Syntactically valid configured origin, with publication delegated to the operator | Same as strict | Same as strict |

Preview supports localhost, local and Docker DNS names, IPv4, bracketed IPv6
and custom ports. All profiles reject malformed origins and invalid policy
fields. External ownership creates neither a managed file nor an HTTP route.

## Requirements and coverage

| Level | Requirement | Local behavior or verification boundary |
| --- | --- | --- |
| MUST | One STSv1 version, one supported mode, and an integer age from 0 to 31557600 seconds. | The renderer fixes `version` and validates `policy_mode` and `max_age`. Tests exercise all three modes, both bounds and invalid values. |
| MUST | At least one MX pattern for `enforce` and `testing`. Repeat the field on separate lines and use ASCII A-label spelling for international names. | Tests verify CRLF, case and order, wildcard placement, A-label spelling, missing or empty MX, and rejection of Unicode, IP literals and line injection. Core screens DNS label syntax. IDNA conversion and live MX matching are deployment and sender concerns. |
| MUST | Discover using HTTPS GET at the fixed policy URL. The sender follows no redirects and rejects responses with status other than 200. | The dynamic route returns 200, supports empty-body HEAD as a library convenience, and returns 405 for unsupported methods. Static and dynamic output share the renderer. The deployed server must serve the filesystem artifact directly. |
| MUST | The policy host presents an unexpired certificate for its DNS-ID with a chain trusted by the sender. | Verify with the sending MTA's trust configuration and the deployed HTTPS server. |
| SHOULD | Senders check for `text/plain` and cache the policy for up to `max_age`. | Both publishers provide `text/plain; charset=us-ascii`. Dynamic HTTP sends `Cache-Control: no-store` and adds no CORS header. RFC 8461 specifies no CORS mechanism or HTTP cache directive. Sender policy caching is separate from HTTP caching. |
| MAY / SHOULD | Senders may impose a timeout and body-size limit. Policy hosts should serve the complete policy within those limits. RFC 8461 suggests one minute and 64 kilobytes. | Verify the deployed transfer size and response time against the target senders' limits. |

## Configuration

The CLI mail starter and its starter schema include a disabled entry. To
prepare a policy, configure the [quick start](#quick-start) fields and explicitly enable the
endpoint after supplying the real MX names and publication origin.

For Symfony dynamic publication, use `mode: dynamic` and nest
`policy_mode`, `max_age` and `mx` under `fields`. The mail policy mode
`testing` is independent of the library validation profile `testing`.

## Live deployment checks

Verify public DNS resolution, the `_mta-sts` TXT record and its policy ID,
the exact HTTPS host and path, TLS certificate identity and trust, and the
actual status, headers and bytes through any proxy or web server. Validate
published MX coverage, SMTP STARTTLS and MX certificates with sending MTAs.
Their cache refresh behavior, policy enforcement and TLS reporting require
live verification. Core generates policy documents and performs local checks.
Policy parsing, extension fields, DNS TXT generation and SMTP inspection are
outside L2.

## Related standards

[`matrix/client`](matrix-client.md).
