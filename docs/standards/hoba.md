# HTTP Origin-Bound Authentication (HOBA)

Path `/.well-known/hoba/{operation}` is disabled by default. [RFC 7486 §6](https://www.rfc-editor.org/rfc/rfc7486.html#section-6)
defines three HOBA-http POST operations. Strict requires HTTPS. Local HTTP
in development and testing does not satisfy the RFC. No files are generated.

## Wiring

Implement `Alianet\WellKnown\Http\HobaHandler` and supply the trusted origin
and raw path to the resolver. Let the resolver read a bounded body.

```php
use Alianet\WellKnown\Http\{Hoba, ServiceResolver};

$resolver = new ServiceResolver(['https://auth.example' => Hoba::providers($handler)]);
```

The handler receives EndpointContext, operation and decoded fields. Return
an EndpointResult. Core sets no-store and nosniff. Unknown operations do
not match and other methods return 405. Configure limits before PHP too.

- `register` accepts up to 65536 bytes of `application/x-www-form-urlencoded`.
  Supply one PEM public key in `pub`. Optional fields are numeric `kidtype`
  and `didtype`, base64url `kid` and UTF-8 `did`. Duplicate and unknown
  names fail. Core checks the PEM envelope and encoding. The application
  validates the actual key, checks identifiers and applies the RFC defaults
  (hashed public key and string device ID). Return empty 200 or 204 with
  `Hobareg: regok` on completion or `Hobareg: reginwork` for pending work.
- `logout` requires a single HOBA Authorization result. Verify the signature,
  origin, realm, expiry and replay protection before returning empty 200 or
  204. Revoke session cookies in the application and prevent TLS resumption
  for logged-out sessions at the TLS terminator.
- `getchal` returns 200 with a fresh unpredictable origin-specific base64url
  challenge (use at least 128 random bits). Supply at most 4096 bytes including
  whitespace. Core strips ASCII spaces, tabs and line breaks and selects
  `text/plain` locally. The RFC specifies no response media type.

Use empty requests for logout and getchal. Supply no other response headers
or bodies. Return an empty 403 on denial. Invalid handler output fails closed.
Authentication challenges in 401 responses, session management, interstitial
pages, key association and HOBA-js are outside this adapter. Keep request
data out of logs. Never submit private keys.

For delegation use `Hoba::providers('/auth')`. A 307 preserves POST and sends
the operation to the same origin under `/auth/`, dropping the query.
The destination must apply the same checks. Cross-origin targets are rejected.
