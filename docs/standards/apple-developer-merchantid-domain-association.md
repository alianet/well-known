# Apple Pay Web Merchant Registration domain verification


**Limited local profile:** only hexadecimal text within the 64 KiB input bound
is supported. Other issued artifact encodings are unsupported. Apple does not
specify this grammar in the cited guidance; no representative original issued
artifact or vendor acceptance has qualified it here. Synthetic fixtures verify
local publication behavior only. See the [0.1.0 scope decision](../release-scope-0.1.0.md).

Publish the public proof issued for Apple Pay Web Merchant Registration API domain verification. Apple retrieves the extensionless file during merchant registration.

Path `/.well-known/apple-developer-merchantid-domain-association`. **Core level L1**. Static and dynamic publication is opt-in.

## Quick start

Keep the sample disabled in shared configuration. Replace its illustrative values before enabling a real deployment. Replace the synthetic `content` with the original issued public proof.

```json
{
  "endpoints": {
    "apple-developer-merchantid-domain-association": {
      "enabled": false,
      "mode": "static",
      "content": "00112233\n"
    }
  }
}
```

Pass the document fields without `enabled` or `mode` as `$fields` in the PHP example. For static files, pass the whole configuration array to the [static publication API](../static-publishing.md).

```php
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Endpoint;

$standard = Standard::AppleMerchant;
$origin = 'https://store.example.com';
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

Set `content` to the exact bytes of the public proof issued for this workflow. The sample hex is synthetic and for local testing only.

## Development and testing

Use `http://localhost:8085` with the `development` or `testing` profile for local preview. Pass the same profile to each Core API in the workflow. See [publication profiles](../validation-profiles.md) for origin rules and diagnostics.

## Example document

Served as `text/plain`.

```text
00112233
```

## Specification and coverage

Core provides L1 publication of an existing Apple-issued public proof in static
or dynamic mode. The endpoint is disabled by default.

## Sources

Reviewed on 2026-12-01. Apple's [Preparing merchant domains for verification](https://developer.apple.com/documentation/applepaywebmerchantregistrationapi/preparing-merchant-domains-for-verification)
and [Register Merchant request](https://developer.apple.com/documentation/applepaywebmerchantregistrationapi/registermerchantrequest)
are living vendor documentation without a visible revision number. The
[Apple Pay Platform Integration Guide](https://developer-mdn.apple.com/download/files/Apple-Pay-Platform-Integration-Guide.pdf)
(June 2025, pp. 10–11) describes the platform integrator workflow. This suffix
has no entry in the [IANA Well-Known URIs registry](https://www.iana.org/assignments/well-known-uris).
The Web Merchant Registration API uses the extensionless filename. This page
covers that filename only.

## Requirements and coverage

| Level | Requirement | Coverage |
| --- | --- | --- |
| MUST | Host the proof at `https://<registered-domain>/.well-known/apple-developer-merchantid-domain-association` on each fully qualified domain being registered before calling Register Merchant. | Core uses the exact root-relative path and binds dynamic publication to the configured origin. Strict mode requires HTTPS on effective port 443 with a qualified DNS name. The operator supplies the registered domain. |
| MUST | Use the file issued for the payment platform integrator ID and identity certificate used to secure the registration request. Serve the original contents. | Core preserves bytes, including case and final line endings. Artifact issuance, authenticity, credential matching and registration timing belong to the operator and Apple. |
| MUST | Expose the file directly to Apple's verifier over HTTPS. | Dynamic publication returns the body on GET with status 200 and without redirection or authentication. Static hosting and application middleware must allow direct retrieval. Check public DNS, firewall access, TLS 1.2 or later, supported cipher suites, certificate trust and SNI against [Apple's server setup guidance](https://developer.apple.com/documentation/applepayontheweb/setting-up-your-server). |
| SHOULD | Use only the issued public artifact as input. Avoid stale cached copies during updates. | Core limits input to a 64 KiB hexadecimal text profile, accepts surrounding ASCII spaces, tabs and line endings, and rejects recognizable PEM private-key markers. HTTP sends `Cache-Control: no-store`. Static cache policy is configured at the web server or CDN. |
| MAY | Omit domain verification when using Apple's Web Merchant Registration API sandbox. | The operator selects the Apple environment. Core's development and testing profiles can preview this endpoint locally with an origin warning. |

The cited API documentation gives the retrieval URL without parameters and
does not specify a public proof grammar, MIME type, HEAD behavior, cache
directives or CORS. Core serves `text/plain` with no CORS headers. Dynamic
publication supports GET and HEAD and returns 405 for other methods. HEAD
returns the same headers as GET and an empty body. Query parameters do not
select or alter the proof. The hexadecimal profile and size limit are local
constraints. The format checks cannot authenticate a proof or identify every
possible encoding of a secret.

## Configuration

Use the original public file contents as the `content` string. For example,
after reading the issued file with `file_get_contents()` and checking that
the read succeeded, use the result as follows in a trusted PHP document
configuration:

```php
return [
    'endpoints' => [
        'apple-developer-merchantid-domain-association' => [
            'enabled' => false,
            'mode' => 'static',
            'content' => $issuedPublicProof,
        ],
    ],
];
```

Symfony uses the same `content` string under the endpoint's `fields` map.
Select `mode: dynamic` for the Symfony HTTP route and import the bundle's
routes. With JSON or YAML configuration, use an encoding that preserves each
byte, including any final CRLF. Avoid trimming, decoding or folding the proof.
Enable the endpoint after configuring the real artifact and origin.

The CLI full template and its disabled-template schema already include this
definition. They omit the proof value so that generated templates cannot
publish example data.

Development and testing accept syntactically valid local origins such as
`http://web:8085` for preview. Proof validation and exact origin routing still
apply. A local preview does not demonstrate Apple acceptance. Core does not
perform live reachability checks, manage certificates, call Register Merchant,
provide merchant validation sessions, or process payments.

## Related standards

[`apple-developer-merchantid-domain-association.txt`](apple-developer-merchantid-domain-association.txt.md), [`apple-developer-domain-association.txt`](apple-developer-domain-association.txt.md).
