# Reputation query templates

Path `/.well-known/repute-template`. **Core level L2**. Disabled by default.

[RFC 7072 §§3.2–3.5](https://www.rfc-editor.org/rfc/rfc7072.html#section-3.2) lets clients discover how to query a reputation service. List templates in preference order. Enable only after testing the corresponding query endpoints.

```json
{
  "endpoints": {
    "repute-template": {
      "enabled": false,
      "mode": "static",
      "templates": [
        "https://{service}/{application}/{subject}{?assertion}",
        "http://{service}/{application}/{subject}/{assertion}"
      ]
    }
  }
}
```

Core supports HTTP and HTTPS origins in all profiles. HTTP offers baseline interoperability but exposes queries in transit. Prefer HTTPS for sensitive data. Use lowercase schemes, the exact host expression `{service}` (the discovery host), an optional numeric port and both `application` and `subject` in each target. The base protocol makes `assertion` optional. Applications may require more variables.

Core checks [RFC 6570 §2](https://www.rfc-editor.org/rfc/rfc6570.html#section-2) expressions including lists, prefixes and explode modifiers. Use ASCII URI literals and percent-encode non-ASCII text. Fragments and credentials in the authority are unsupported. Never embed keys or credentials. Verify that empty optional values still produce unambiguous requests on your server. Core does not expand templates, check application semantics or serve reputation answers.

The file contains up to 256 KiB of `text/plain; charset=utf-8` with CRLF between templates and no trailing separator. GET and HEAD use `Cache-Control: public, max-age=86400`. Other methods return 405. Configure the recommended `Expires` header one day ahead on the serving proxy. Without it RFC 7072 recommends clients wait at least one day before refreshing.
