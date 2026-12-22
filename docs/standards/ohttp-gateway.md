# Oblivious HTTP gateway

Path `/.well-known/ohttp-gateway` is disabled by default. No static file is created.
Use HTTPS on the target host. Development and testing allow local HTTP.

```php
use Alianet\WellKnown\Http\{OhttpGateway, ServiceResolver};

// $handler implements Alianet\WellKnown\Http\OhttpGatewayHandler.
$resolver = new ServiceResolver(['https://target.example' => [new OhttpGateway($handler)]]);
```

[RFC 9540 §§5–7](https://www.rfc-editor.org/rfc/rfc9540.html#section-5)
defines discovery and permits redirects for both exchanges. To redirect,
pass a fixed local path such as `/gateway` or a safe HTTPS URL without a
query instead of the handler. A 307 preserves POST. Clients and relays must
follow redirects independently.

* GET requires explicit `Accept: application/ohttp-keys` here (406 otherwise).
  HEAD returns the same headers without a body. Supply consistent public
  key configurations via `keyConfigurations(Origin)`. Each entry has a
  two-byte big-endian length, key ID, KEM ID, public key and length-prefixed
  KDF/AEAD pairs. Core checks outer lengths only.
* POST requires `Content-Type: message/ohttp-req` (415 otherwise).
  `encapsulateResponse(Origin, string)` receives the original bytes with
  the key ID, KEM, KDF and AEAD identifiers, encapsulated key and ciphertext.
  Return a headerless EndpointResult with 200 and a nonce plus encrypted
  response. Core emits `message/ohttp-res`. Reject invalid input with an
  empty 400. Encapsulate errors after successful decapsulation.
* Other methods return 405. Expect returns 417. Enforce the same rules at
  the edge before automatic 100 Continue handling. Responses use no-store.
  Local limits are 1 MiB per body and zero request bytes for GET and HEAD.
  Keep private keys in application storage. PEM marker filtering cannot
  detect arbitrary secrets.

The application owns DNS advertisement, relay policy, key rotation, HPKE,
binary HTTP, algorithm and message validation, replay protection and target
authorization under [RFC 9458 §§3–6, 9](https://www.rfc-editor.org/rfc/rfc9458.html).
