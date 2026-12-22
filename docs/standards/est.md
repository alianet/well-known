# Enrollment over Secure Transport

Path `/.well-known/est/{operation}` handles certificate enrollment over HTTPS.
An optional CA label precedes the operation. Disabled by default. No static file is generated.

Register an application implementing `Http\EstHandler` with the Core service resolver.

```php
use Alianet\WellKnown\Http\Est;
use Alianet\WellKnown\Http\ServiceResolver;

$resolver = new ServiceResolver([
    'https://ca.example' => Est::providers($handler, ['devices']),
]);
$result = $resolver->resolve($context);
```

The service is disabled by default. Both `/.well-known/est/{operation}` and
`/.well-known/est/devices/{operation}` are available in this example. The prefix
alone has no route. Configure up to 64 unique literal CA labels of 1–64 ASCII
bytes using letters, digits, hyphens, underscores and interior dots. Leading
dots, consecutive dots and all six operation names (case insensitive) are excluded.

| Operation | Method | Success body on 200 |
| --- | --- | --- |
| cacerts | GET, HEAD | application/pkcs7-mime (certs-only CA chain) |
| csrattrs | GET, HEAD | application/csrattrs |
| simpleenroll, simplereenroll | POST application/pkcs10 | application/pkcs7-mime with smime-type=certs-only (issued certificate only) |

HEAD is an HTTP convenience and suppresses the response body. GET and HEAD take
no body. The handler receives the original context including authorization,
a nullable CA label and the operation. POST and 200 bodies use standard padded
base64 of DER, up to 1 MiB each including whitespace. CR, LF, tab and space
are tolerated. Content-Transfer-Encoding is ignored and omitted on output.
Core sets the response type, no-store and nosniff. Return an EndpointResult
without headers for 200, empty 204 (csrattrs only) or a supported empty error
(400, 403, 404, 406, 409, 413, 415, 422, 429, 500, 502, 503, 504).
For deferred enrollment return empty 202 with one Retry-After in seconds
(1–9 digits). For 401 supply only WWW-Authenticate with a scheme and challenge.
Core supplies safe text for enrollment errors. Use trusted challenge values. Invalid handler results fail closed.

The application must verify ASN.1, CSR signatures and proof of possession,
client identity, CA permissions, renewal policy, certificate chains and CSR
attributes. Base64 and PEM marker checks cannot identify arbitrary secrets.
Never log headers, bodies or contexts. Enforce size and time limits before PHP.
Use authenticated TLS 1.2 or newer. HTTP in development/testing is for local
tests only. For delegation use `Est::redirects($origin, $httpsTarget, $labels)`.
307 retains the path and method and drops the query. Prevent loops. Require
user consent for cross-origin POST, reauthenticate, verify the new TLS peer
and regenerate channel-bound requests. Never forward credentials blindly.

[EST §§3–4](https://www.rfc-editor.org/rfc/rfc7030.html),
[encoding](https://www.rfc-editor.org/rfc/rfc8951.html),
[TLS](https://www.rfc-editor.org/rfc/rfc8996.html) and
[CSR attributes](https://www.rfc-editor.org/rfc/rfc9908.html) apply.
Use an external implementation for fullcmc, serverkeygen and
[EST over CoAP](https://www.rfc-editor.org/rfc/rfc9148.html).
