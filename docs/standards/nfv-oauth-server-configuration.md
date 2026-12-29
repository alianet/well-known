# ETSI NFV OAuth server metadata

Path `/.well-known/nfv-oauth-server-configuration`. NFV API consumers use this document to locate the token endpoint and public keys and discover server capabilities.

[ETSI GS NFV-SEC 022 V2.7.1 §5.1.4](https://www.etsi.org/deliver/etsi_gs/NFV-SEC/001_099/022/02.07.01_60/gs_NFV-SEC022v020701p.pdf) defines the JSON object in Table 5.1.4-1.
Use `Standard::NfvOAuthServer` and supply every field shown below. Replace sample values before enabling.

```json
{
  "endpoints": {
    "nfv-oauth-server-configuration": {
      "enabled": false,
      "issuer": "https://example.com",
      "token_endpoint": "https://example.com/token",
      "jwks_uri": "https://example.com/keys",
      "response_types_supported": [
        "token nfv_token"
      ],
      "grant_types_supported": [
        "client_credentials"
      ],
      "nfv_token_signing_alg_values_supported": [
        "RS256"
      ],
      "tls_client_certificate_bound_access_tokens": true
    }
  }
}
```

Serve HTTPS GET with 200 and `application/json`. Core supports HEAD and returns 405 for other methods.
Static generation requires a root issuer. For `https://example.com/team`, use dynamic discovery
at `/.well-known/nfv-oauth-server-configuration/team`. The configured origin must match.
Development and testing allow HTTP issuers with warnings. Advertised endpoints still require HTTPS.

Include the combined response type `token nfv_token`, the grant `client_credentials` and signing
algorithm `RS256`. Only enable publication if the server supports certificate-bound tokens.
Optional fields cover authorization and registration URLs, scopes, encryption algorithms,
authentication methods and signing algorithms, claims and request URI registration.
Empty optional lists are omitted. Core restricts publication to the table fields and 256 KiB.
Ensure the issuer matches WebFinger and token `iss` exactly. Core does not fetch keys,
check live mTLS support, issue tokens or perform WebFinger discovery.
