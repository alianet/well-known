# Apple Pay merchant portal domain verification


**Limited local profile:** only hexadecimal text within the 64 KiB input bound
is supported. Other issued artifact encodings are unsupported. Apple does not
specify this grammar in the cited guidance; no representative original issued
artifact or vendor acceptance has qualified it here. Synthetic fixtures verify
local publication behavior only. See the [0.1.0 scope decision](../release-scope-0.1.0.md).

Publish the public proof issued through the Apple Pay merchant portal. Apple retrieves the .txt file from the domain being verified.

Path `/.well-known/apple-developer-merchantid-domain-association.txt`. **Core level L1**. Static and dynamic publication is opt-in.

## Quick start

Keep the sample disabled in shared configuration. Replace its illustrative values before enabling a real deployment. Replace the synthetic `content` with the original issued public proof.

```json
{
  "endpoints": {
    "apple-developer-merchantid-domain-association.txt": {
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

$standard = Standard::AppleMerchantTxt;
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

## Specification and implementation

[Apple TN3103](https://developer.apple.com/documentation/technotes/tn3103-apple-pay-on-the-web-troubleshooting-guide#Domain-verification)
documents the merchant portal workflow and its `.txt` path. Use the
artifact issued for this workflow and host. Apple expires the file seven
days after generation. Generate and publish a fresh file if verification
has not completed by then.

The same [byte-preserving validation and transport rules](apple-developer-merchantid-domain-association.md#requirements-and-coverage) apply to this variant. Core screens the size and hexadecimal form of the supplied public proof, rejects recognizable private-key markers and preserves the original bytes including line endings. Authenticity and linkage to the registered domain are checked by Apple.

Use direct HTTPS on effective port 443 at a qualified DNS name. Serve
status 200 with the exact bytes and keep the path free of authentication
challenges and redirects. Core uses `text/plain` and sends
`Cache-Control: no-store` in dynamic mode. Verify public DNS, reachability,
TLS 1.2 or later, cipher suites and certificate trust before submitting
the domain to Apple. Local rendering verifies the transport preview and
document shape. Apple verification, payments and certificate management
are handled separately.

## Related standards

[`apple-developer-merchantid-domain-association`](apple-developer-merchantid-domain-association.md), [`apple-developer-domain-association.txt`](apple-developer-domain-association.txt.md).
