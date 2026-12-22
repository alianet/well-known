# Related Website Sets

`/.well-known/related-website-set.json` is disabled by default.
IANA marks this registration as deprecated. Validation reports
`deprecated_registration` and allows publication.

Supply a trusted UTF-8 JSON file in `content` (maximum 256 KiB).
Review the file for secrets and replace the example before enabling it.
This example is for a member at `https://example.com`. It must point to a
different primary. To publish a primary file, set `role` to `primary` alongside
`mediaType` and match the publishing origin. Core preserves the original bytes.

```json
{
  "endpoints": {
    "related-website-set.json": {
      "enabled": false,
      "mediaType": "application/json",
      "content": "{\"primary\":\"https://owner.example\"}"
    }
  }
}
```

In PHP, use `file_get_contents(__DIR__ . '/related-website-set.json')`
for the content of a trusted local file. Core serves those bytes unchanged.
The local HTTP policy uses GET and HEAD (empty body), 405 for other methods,
`application/json` and `Cache-Control: no-store`. Strict publication requires
HTTPS. Development and testing allow local HTTP with the same file checks.

## Primary and member files

The archived [Google specification](https://github.com/GoogleChrome/related-website-sets/blob/main/Well-Known-Specification.md)
requires `primary` for both roles. Set `role` explicitly to `member` or `primary`
in configuration to enforce a role. Otherwise any of the four primary details
below selects the primary role. With none, Core assumes a member.
Use publication validation with an origin to check the relationship.

```json
{
  "primary": "https://owner.example",
  "associatedSites": ["https://shop.example"],
  "serviceSites": ["https://login.example"],
  "ccTLDs": {"https://shop.example": ["https://shop.de"]},
  "rationaleBySite": {
    "https://shop.example": "The store displays our shared brand",
    "https://login.example": "Handles sign-in across the group"
  }
}
```

Google's `dependentRequired` entries contain explanatory prose. Core interprets
them as one nonblank `rationaleBySite` string per associated or service site,
following [Google's example](https://privacysandbox.google.com/resources/case-studies/mercado-libre).
Map aliases to the primary or listed sites. Every site and alias must be unique
after origin normalization. Use HTTPS origins without paths. Development and
testing allow HTTP sites with a warning. Extra JSON properties are preserved.
Duplicate keys, control characters in strings, private PEM markers and private
JWK material are rejected. Decoder depth is limited to 64.

Core does not verify registrable domains, ownership, country-code equivalence,
explanations, browser acceptance or files on other hosts.
