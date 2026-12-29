# SD-JWT VC issuer metadata

Path `/.well-known/jwt-vc-issuer`. Publish public verification keys or a URL for a JWK Set.
[SD-JWT VC draft 28, §§3–4](https://datatracker.ietf.org/doc/html/draft-ietf-oauth-sd-jwt-vc-28#section-4)
requires GET and `application/json`. Copy the issuer exactly from the JWT `iss`, including case and any final slash.
Use the publication origin and exactly one of `jwks_uri` or `jwks`. Replace the example values before enabling publication.

Save this example as `well-known.json`.

```json
{
  "endpoints": {
    "jwt-vc-issuer": {
      "enabled": false,
      "mode": "static",
      "issuer": "https://example.com",
      "jwks_uri": "https://example.com/keys"
    }
  }
}
```

## Publication

Core level L2. Static generation supports root issuers. Dynamic GET returns 200, HEAD omits the body and other methods return 405.
For `https://example.com/Tenant/` remove the final slash only when deriving the request path
`/.well-known/jwt-vc-issuer/Tenant`. Never alter the JSON issuer.
Queries, fragments and dot segments are forbidden in issuer identifiers. Core also restricts paths to safe unreserved segments.
Both URLs require HTTPS in strict mode. Development and testing allow HTTP with warnings for local previews only.

The encoded document limit is 256 KiB. Inline `jwks` uses the public [JWK Set](jwks.json.md) profile.
Only the three defined fields are supported for authoring. Serve static files with the same MIME and freshness policy
as dynamic responses (`Cache-Control: public, max-age=300`). Plan key rotation around the cache lifetime.
Operators must verify TLS, remote JWK Set validity and availability. Consumers must bound retrieval,
validate redirect targets, reject errors, compare the issuer exactly and verify signatures.
Core does not retrieve keys, issue credentials or establish trust.
