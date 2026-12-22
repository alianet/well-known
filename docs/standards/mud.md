# Manufacturer Usage Description (MUD)

[IANA](https://www.iana.org/assignments/well-known-uris/) registered `mud` on
2016-11-23 and lists it as obsoleted (modified 2021-12-28) without a specification.
[An early draft §15.3](https://datatracker.ietf.org/doc/html/draft-ietf-opsawg-mud-01#section-15.3)
requested the suffix. [Draft 15](https://datatracker.ietf.org/doc/html/draft-ietf-opsawg-mud-15)
used additional path segments. [RFC 8520 §§1.5–1.6, 6 and 17.5](https://www.rfc-editor.org/rfc/rfc8520.html)
describes HTTPS retrieval and the MUD media type without reserving this path.

Core serves only `/.well-known/mud` for legacy deployments. The endpoint starts
disabled. Validation reports `deprecated_registration` and permits publication.

```php
use Alianet\WellKnown\Document\Configuration;

$config = Configuration::fromArray(['endpoints' => ['mud' => [
    'enabled' => false,
    'mediaType' => 'application/mud+json',
    'content' => file_get_contents(__DIR__ . '/public-device.json'),
]]]);
```

Supply the file contents as a string and explicitly choose `application/mud+json`
or the local compatibility type `application/json`. Core checks for a UTF-8 JSON
object up to 256 KiB with unique member names (JSON decoder depth limit 64).
It rejects control characters in strings, PEM private key
markers and private JWK material. Review the file for secrets before enabling it.
Bytes including formatting are preserved. The catalog shows the preferred type.
The configured type is used for GET and HEAD with `Cache-Control: no-store`.
HEAD has no body. Other methods return 405. Use HTTPS in strict mode.
Development and testing allow local HTTP while retaining file checks.

The operator supplies a complete document and handles YANG and ACL validation,
signature publication and verification, and device discovery. Core does not
enforce RFC 8520 fields or certify device policies.

For JSON configuration, replace the empty example with your reviewed file
before enabling it. The example illustrates the configuration envelope only.

```json
{
  "endpoints": {
    "mud": {
      "enabled": false,
      "mediaType": "application/mud+json",
      "content": "{}"
    }
  }
}
```
