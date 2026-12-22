# STUN key delivery

Path `/.well-known/stun-key` delivers STUN keys over mutually authenticated HTTPS. Disabled by default in every profile.

[RFC 7635 §4.1.1](https://www.rfc-editor.org/rfc/rfc7635.html#section-4.1.1)
describes an optional way for an authorization server to provision a STUN
server. This service is disabled by default. Register it only behind HTTPS
with mandatory TLS client certificate verification in every profile.

```php
use Alianet\WellKnown\Http\ServiceResolver;
use Alianet\WellKnown\Http\StunKey;

$resolver = new ServiceResolver(['https://as.example' => [new StunKey($handler)]]);
```

Implement `Alianet\WellKnown\Http\StunKeyHandler`. In
`authorizeClientCertificate`, obtain the verified peer identity from trusted
request-scoped TLS state. Deny missing identity and check its permission for
the exact origin, service and server name. Never trust a client-supplied header.
Core cannot verify a TLS handshake. Pass a trusted origin and the raw query.

Use `GET /.well-known/stun-key?service=stun&name=turn1%40example.com`.
The RFC example uses stun and its parameter description mentions TURN.
This profile accepts lowercase stun or turn, exactly one name (1–255 ASCII
letters, digits or `._@:+-`), no extra parameters, at most 1024 query bytes
and no body. Percent decoding happens once. HEAD checks permission without
issuing a key. Other methods return 405.

For authorized GET, `issue` returns an array with `key` (32 fresh random
bytes), `kid` (unique identifier of 1–128 ASCII letters, digits or `+/_=-`)
and `exp` (future integer Unix time). Core emits application/json with
base64url unpadded `k`, `exp`, `kid` and string `enc` set to A256GCM.
Only the mandatory algorithm is supported. Invalid results and exceptions
yield an empty 500 through ServiceResolver. Denials yield 403.

Do not store the response in logs, profiler traces, proxy buffers or caches.
Emit it immediately with the supplied private, no-store policy. Disable
response capture and buffering throughout the stack. The application owns
key generation, rotation, storage, expiry enforcement, rate limiting and
STUN token processing. There is no static file or redirect.
