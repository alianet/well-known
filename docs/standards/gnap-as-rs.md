# GNAP authorization server discovery for resource servers

Path `/.well-known/gnap-as-rs`. Resource servers use this document to discover the authorization server's GNAP endpoints and capabilities.

[RFC 9767 §3.1](https://www.rfc-editor.org/rfc/rfc9767.html#section-3.1) defines one JSON object.
Core serves `application/json` with `Cache-Control: no-store`, supports GET and HEAD and returns 405 for other methods.

```json
{
  "endpoints": {
    "gnap-as-rs": {
      "enabled": false,
      "grant_request_endpoint": "https://example.com/grant",
      "introspection_endpoint": "https://example.com/introspect",
      "resource_registration_endpoint": "https://example.com/register",
      "token_formats_supported": ["jwt-signed"],
      "key_proofs_supported": ["httpsig"]
    }
  }
}
```

Replace the example URLs and remove unsupported capabilities before enabling.
Use the exact grant request URL used by clients. Its scheme, host and effective port must match
the publication origin. The discovery path stays fixed even for a grant URL with a path or query.
Include the introspection and dynamic resource registration URLs whenever those features are offered.
All endpoints require HTTPS without credentials or fragments. Development and testing accept HTTP
with warnings. Never put secrets in these public URLs.

Core accepts the five [IANA GNAP](https://www.iana.org/assignments/gnap/gnap.xhtml) discovery fields.
Optional token formats are `jwt-signed`, `jwt-encrypted`, `macaroon`, `biscuit` and `zcap`.
Optional proof methods are `httpsig`, `mtls`, `jwsd` and `jws`. Omit empty lists.
Core enforces non-empty lists and a 256 KiB document limit. It does not fetch URLs,
verify deployed capabilities, issue grants or implement protected GNAP operations.
The [Wire API](../wire.md) supplies header rules for this document but no reader.
