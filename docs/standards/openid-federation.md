# OpenID Federation Entity Configuration

Publish a supplied, self-issued Entity Configuration JWT without changing its bytes.

Path `/.well-known/openid-federation`. Replace the disabled example with a verified public JWT before enabling publication. Its sample signature and key are synthetic. Rotate before `exp`. Never supply a private key.

Core level L1. [OpenID Federation 1.0 Final §§3 and 9](https://openid.net/specs/openid-federation-1_0.html#section-9) specifies HTTPS GET and a 200 response with `application/entity-statement+jwt`. Dynamic publication uses no-store, HEAD without a body, 405 for other methods and empty 503 on expiry. Static files require web server headers and timely replacement or removal.

```json
{
  "endpoints": {
    "openid-federation": {
      "enabled": false,
      "content": "eyJ0eXAiOiJlbnRpdHktc3RhdGVtZW50K2p3dCIsImFsZyI6IkVkRFNBIiwia2lkIjoiZGVtbyJ9.eyJpc3MiOiJodHRwczovL2V4YW1wbGUuY29tIiwic3ViIjoiaHR0cHM6Ly9leGFtcGxlLmNvbSIsImlhdCI6MTcwMDAwMDAwMCwiZXhwIjo0MTAyNDQ0ODAwLCJqd2tzIjp7ImtleXMiOlt7ImtpZCI6ImRlbW8iLCJrdHkiOiJPS1AiLCJjcnYiOiJFZDI1NTE5IiwieCI6IkFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUEifV19fQ.ZGVtbw"
    }
  }
}
```

Pass `['content' => $jwt]` to `Standard::OpenIdFederation->provide()`. Bind to the publication origin with `Endpoint::discovery($document, $origin)` or use the [static publication API](../static-publishing.md).

The compact JWS must fit 65,536 bytes including the signature, without padding or whitespace. The protected header accepts only `typ` equal to `entity-statement+jwt`, a matching `kid` and an asymmetric `alg` (RS, PS or ES with 256, 384 or 512, EdDSA, Ed25519 or Ed448). Supply public signing keys in `jwks.keys` using the Core [JWK profile](jwks.json.md) with unique identifiers. Use identical `iss` and `sub` at the publication origin, including the exact path and any trailing slash. Dynamic publication appends the suffix after removing one trailing slash. For example, `https://example.com/tenant/op/` publishes only at `/tenant/op/.well-known/openid-federation`. Core uses the shared discovery path profile with unreserved ASCII segments and excludes dot segments, nested `.well-known`, repeated slashes, escapes, queries and fragments. Static generation supports root entities only. Development and testing allow HTTP with warnings. Integer epoch seconds must satisfy `iat < now < exp`.

When supplied, `authority_hints` and `trust_anchor_hints` must be non-empty arrays of HTTPS entity identifiers. Each entity type in `metadata` must map to a JSON object, which may be empty. Direct parameters of that object cannot be null. Each item in `trust_marks` must supply non-blank strings for `trust_mark_type` and `trust_mark`. Operators must verify the embedded JWT and match its type to the outer declaration.

Core checks structure only. Verify signature, key suitability and trust chains separately. Critical extensions and subordinate statements are unsupported. Operators must check role-specific metadata, including `metadata.federation_entity` for intermediates and anchors, and supply `authority_hints` when superiors exist. Core does not implement federation error documents or other federation APIs.
