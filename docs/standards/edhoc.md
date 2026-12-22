# EDHOC key exchange

An external CoAP service owns `/.well-known/edhoc`. The catalog is available
offline and enables nothing by default.

```php
use Alianet\WellKnown\Http\Edhoc;

$path = Edhoc::path()->template;
$messageType = Edhoc::MEDIA_TYPE;
```

Omit `edhoc` from Core document and redirect settings. All profiles reject
HTTP service definitions under this suffix. The Symfony bundle can record
external ownership. There are no document fields or key settings.

[RFC 9528 §3.9](https://www.rfc-editor.org/rfc/rfc9528.html#section-3.9)
allows mixed transports, including HTTP along the path.
[Appendix A.2](https://www.rfc-editor.org/rfc/rfc9528.html#appendix-A.2)
defines CoAP POST and 2.04 Changed at the registered path. Applications
may discover a different path via `core.edhoc`. Core describes only the
registered path.

- Forward flow starts with CBOR true before message_1. The client prefixes
  message_3 with C_R.
- Reverse flow starts with an empty POST. The client prefixes message_2
  and optional message_4 with C_I.
- The catalog type `application/edhoc+cbor-seq` (64) describes unprefixed
  messages, including EDHOC error responses with a CoAP error code.
  Prefixed messages use `application/cid-edhoc+cbor-seq` (65).
  [Neither type requires parameters](https://www.rfc-editor.org/rfc/rfc9528.html#section-10.8).

Verify session correlation, message sizes and peer authentication on the
CoAP service. That service manages CBOR, credentials, key exchange and
any OSCORE context. Core neither handles packets nor verifies the exchange.
