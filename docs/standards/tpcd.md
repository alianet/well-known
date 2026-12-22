# Third-party cookie grace period

`/.well-known/tpcd/grace-period.json` is disabled by default.
IANA marks this registration as deprecated. Validation reports
`deprecated_registration` and allows publication.

Supply a trusted UTF-8 JSON file in `content` (maximum 256 KiB).
Review the file for secrets and replace the example before enabling it.
Set at least one of `FirstPartyOptOutPercentage`, `ThirdPartyOptOutPercentage`
or `SubdomainOptOuts`. Percentages must be 0, 25, 50 or 100. Additional JSON
members are preserved. Only the exact file path is served. Configure the web
server to return 404 for `/.well-known/tpcd` instead of redirecting to a directory.

```json
{
  "endpoints": {
    "tpcd/grace-period.json": {
      "enabled": false,
      "mediaType": "application/json",
      "content": "{\"FirstPartyOptOutPercentage\":25}"
    }
  }
}
```

In PHP, use `file_get_contents(__DIR__ . '/grace-period.json')`
for the content of a trusted local file. Core serves those bytes unchanged.
The local HTTP policy uses GET and HEAD (empty body), 405 for other methods,
`application/json` and `Cache-Control: no-store`. Strict publication requires
HTTPS. Development and testing allow local HTTP with the same file checks.

## File validation

The [Content schema](https://github.com/explainers-by-googlers/3pcd-grace-period-opt-out/blob/0f25a3788e4fc5bce5d53991b3e57305ded133ee/well-known-specification.md#content)
allows an empty `SubdomainOptOuts` array. Each entry is an object with optional
`Subdomain` (string), `MatchSubdomains` (boolean) and either or both party
percentages. Unknown members alone cannot satisfy the top-level requirement.
Core rejects duplicate members, control characters in strings and recognized
private key material even inside extensions. The operator checks domain scope
and eligibility. Publication does not imply browser support.
