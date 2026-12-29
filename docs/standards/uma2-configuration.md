# UMA 2.0 authorization server metadata

Path `/.well-known/uma2-configuration`. Discover the authorization server, its optional claims interaction endpoint and supported UMA profile URIs.

[UMA 2.0 Grant §2](https://docs.kantarainitiative.org/uma/wg/rec-oauth-uma-grant-2.0.html#as-config)
appends the suffix to the issuer. For `https://example.com/team`, serve
`/team/.well-known/uma2-configuration` dynamically. Static generation supports root issuers only.
GET returns JSON as `application/json`. HEAD omits the body.

```json
{
  "endpoints": {
    "uma2-configuration": {
      "enabled": false,
      "issuer": "https://example.com",
      "authorization_endpoint": "https://example.com/authorize",
      "token_endpoint": "https://example.com/token",
      "response_types_supported": ["code"],
      "grant_types_supported": ["authorization_code", "urn:ietf:params:oauth:grant-type:uma-ticket"],
      "claims_interaction_endpoint": "https://example.com/claims",
      "uma_profiles_supported": ["https://example.com/profiles/bearer"]
    }
  }
}
```

Replace the example values before enabling. The [OAuth server profile](oauth-authorization-server.md)
governs required fields and conditional endpoints. Empty optional lists are omitted per
[RFC 8414 §3.2](https://www.rfc-editor.org/rfc/rfc8414.html#section-3.2).
Use an HTTPS claims endpoint without a fragment. Each profile identifier must be an absolute URI.
Only development and testing allow HTTP issuers with warnings. Origin binding and safe path rules still apply.
Core publishes metadata up to 256 KiB. It does not implement claims gathering, client registration,
ticket exchange or verification of remote services.
