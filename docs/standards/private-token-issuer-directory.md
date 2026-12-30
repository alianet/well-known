# Privacy Pass issuer directory

Path `/.well-known/private-token-issuer-directory`. Clients discover the request URL and ordered public keys for Privacy Pass issuance.

[RFC 9578 §4](https://www.rfc-editor.org/rfc/rfc9578.html#section-4) defines the JSON directory.
Serve it over HTTPS as `application/private-token-issuer-directory`. Core supports GET and HEAD,
returns 405 for other methods and allows five minutes of caching. Plan key overlap accordingly.
Use a separate subdomain per directory and prefer a same-origin issuance endpoint.

```json
{
  "endpoints": {
    "private-token-issuer-directory": {
      "enabled": false,
      "issuer-request-uri": "/request",
      "token-keys": [
        {
          "token-type": 1,
          "token-key": "A6qHyiK-iwU3jrHHHvMgrXRuHTtii6ebmFn3QeCCVCo4VQLyXb9VKWw6VF44cnYKtw=="
        }
      ]
    }
  }
}
```

Replace the example public point before enabling. Use an absolute HTTPS URL or a percent-encoded
relative reference without an authority or fragment. HTTP is for development and testing only.
Supply at least one key in preference order. Repeated types allow rotation. Optional `not-before`
is an integer count of Unix seconds from zero. Encode public bytes as canonical padded base64url.

In PHP, use `Alianet\WellKnown\Document\PrivacyPassTokenType` for the types defined in
[RFC 9578 §8.2](https://www.rfc-editor.org/rfc/rfc9578.html#section-8.2).
Pass `PrivacyPassTokenType::Voprf->value` (1) or `PrivacyPassTokenType::BlindRsa->value` (2)
as the integer `token-type`. Use `PrivacyPassTokenType::tryFrom($type)?->description()`
for a display label. A missing label does not determine whether the integer is allowed.

Core checks compressed P-384 framing for type 1 and RSA-2048 PSS SPKI framing for type 2; that
framing also proves the bytes are a public key, so private material cannot pass as either type.
Any other two-octet type (`0`–`65535`) is published verbatim: Core cannot know its encoding, so
it verifies only that the key is padded base64url and serves it unchanged. **For such types Core
cannot verify that the material is a public key — the issuer alone is responsible for supplying
genuine public keys. A private key supplied for an unknown type would be served as given.** Code
points the IANA Privacy Pass Token Type registry marks RESERVED (`0x0000`, `0x02AA`, `0x1132`, …)
are rejected, as they must never be published. It limits the directory to 256 KiB. It does not
validate curve membership, key ownership or issuance behavior. The [Wire API](../wire.md)
supplies header rules for this document but no reader.
