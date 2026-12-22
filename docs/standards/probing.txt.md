# Network probe description

Path `/.well-known/probing.txt`. **Core level L2**. Disabled by default.

Use this file to tell recipients what your network measurements do and how to reach the operator. Replace all examples and choose a future expiry before enabling publication.

[RFC 9511 §2.2](https://www.rfc-editor.org/rfc/rfc9511.html#section-2.2) recommends all five fields. The [RFC 9116 grammar](https://www.rfc-editor.org/rfc/rfc9116.html#section-4) requires at least one contact and exactly one expiry. Supply ordered HTTPS, mailto or tel URIs and a future RFC 3339 timestamp. Renew within a year and regenerate static files before expiry.

Optional `canonical` must include the exact public URL when set. Use one nonblank line for `description` and a list of language tags such as `en` or `pl-PL` for `preferred_languages`. Review the text for sensitive information.

```json
{
  "endpoints": {
    "probing.txt": {
      "enabled": false,
      "mode": "static",
      "contact": ["mailto:lab@example.com"],
      "expires": "2030-01-01T00:00:00Z",
      "canonical": ["https://example.com/.well-known/probing.txt"],
      "preferred_languages": ["en", "pl"],
      "description": "We measure IPv6 reachability."
    }
  }
}
```

Core emits unsigned UTF-8 text with LF endings up to 256 KiB. Language tags support two or three letters and an optional two-letter or three-digit region. The publication policy uses HTTPS in strict mode. Development and testing allow HTTP origins and matching HTTP canonical URLs for preview. Serve GET and HEAD with `text/plain; charset=utf-8` and no-store. Other methods receive 405. Dynamic GET and HEAD return 503 with an empty body at and after expiry. These HTTP choices follow local policy. DNS setup, probe attribution and verification of operator claims remain outside Core.
