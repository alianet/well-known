# Certificate management over HTTP

Path `/.well-known/cmp` accepts POST with one DER PKIMessage as
`application/pkixcmp`. Disabled by default. No static file is generated.

```php
use Alianet\WellKnown\Http\Cmp;
use Alianet\WellKnown\Http\ServiceResolver;

$resolver = new ServiceResolver(['https://ca.example' => Cmp::providers($handler, ['devices'])]);
```

Implement `Alianet\WellKnown\Http\CmpHandler`. Its handle method receives
the original EndpointContext, nullable profile and nullable operation.
The base URI and each configured `/p/{profile}` accept an optional
`/{operation}` from the [IANA HTTP list](https://www.iana.org/assignments/cmp/).
Labels are case-sensitive. Configure up to 64 distinct profiles of 1–64 ASCII
letters, digits, underscores, hyphens or internal dots. Leading dots, double
dots and encoded paths do not match. Unknown profiles have no route.

Return an EndpointResult without headers. Core sets no-store and the CMP
media type for nonempty bodies. Use 200 with a binary reply, including for
CMP-level rejection. HTTP errors 400, 403, 404, 406, 409, 413, 415, 422, 429,
500, 502, 503 and 504 may carry a CMP reply. For announcements only, return
empty 201 for stored or existing data, empty 202 for deferred processing,
or an empty error. The handler decides which messages are announcements.
Both directions enforce a local 1 MiB limit and reject PEM private key markers.
Limit buffering and idle time before PHP.

Core treats bytes as opaque. The application must validate DER, header
(pvno, sender, recipient), body, message protection and certificates under
[RFC 9810 §5](https://www.rfc-editor.org/rfc/rfc9810.html#section-5).
Authenticate peers, bind transactions and authorize each operation independently
of URI labels. Never return secrets or raw diagnostics.

[RFC 9811 §§3–5](https://www.rfc-editor.org/rfc/rfc9811.html#section-3)
permits HTTP in all profiles. Prefer authenticated HTTPS for privacy.
For temporary delegation use `Cmp::redirects($origin, $httpsOrigin, ['devices'])`
instead of providers. A 307 preserves the path and drops the query. Only
trust a separate fixed destination. Prevent loops and unintended POST replay.
[RFC 9482 CoAP](https://www.rfc-editor.org/rfc/rfc9482.html) is external.
