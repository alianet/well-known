# Privacy Sandbox attestations

`/.well-known/privacy-sandbox-attestations.json` is disabled by default.
IANA marks this registration as deprecated. Validation reports
`deprecated_registration` and allows publication.

Supply the original public Google file as a string in `content` (maximum 256 KiB).
Review the file for secrets. Replace the synthetic example before enabling it.
Keep all whitespace, including the final newline.

The archived [Google explainer](https://github.com/privacysandbox/attestation#validation-and-transparency-framework)
describes the enrolled site's path and file fields. It provides no formal JSON schema.
Core checks the eight fields illustrated below. Versions and epoch seconds accept
unsigned integers or decimal strings. The token and enrollment ID must be
non-empty strings. The policy URL must use HTTP or HTTPS without credentials. Platforms must form a non-empty list or map of
non-empty objects. Unknown fields are preserved. UTF-8 JSON objects must have
unique keys (decoder depth limit 64). Control characters in strings, private PEM
markers and private JWK material fail validation.

```json
{
  "endpoints": {
    "privacy-sandbox-attestations.json": {
      "enabled": false,
      "mediaType": "application/json",
      "content": "{\"attestation_parser_version\":1,\"attestation_version\":1,\"privacy_policy\":\"https://example.com/privacy\",\"ownership_token\":\"sample\",\"issued_seconds_since_epoch\":1700000000,\"expiry_seconds_since_epoch\":1800000000,\"enrollment_id\":\"demo\",\"platform_attestations\":{\"web\":{\"topics_api\":[{\"ServiceNotUsedForIdentifyingUserAcrossSites\":true}]}}}"
    }
  }
}
```

In PHP, use `file_get_contents(__DIR__ . '/privacy-sandbox-attestations.json')`
for the content of a trusted local file. Core serves those bytes unchanged.
The local HTTP policy uses GET and HEAD (empty body), 405 for other methods,
`application/json` and `Cache-Control: no-store`. Strict publication requires
HTTPS. Development and testing allow local HTTP with the same file checks.

Verify the original bytes, ownership, policy link, dates, API commitments and
translation markers independently. Core cannot authenticate the issuer, grant
API access or detect edits made before import.
