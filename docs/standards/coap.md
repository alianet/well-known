# CoAP over WebSockets

The external service is disabled by default. Core exposes a fixed template and validates a separate HTTP(S) handshake upstream. It has no document fields, MIME type, managed methods or publication modes.

```php
use Alianet\WellKnown\Http\Coap;
use Alianet\WellKnown\Http\Origin;

$path = Coap::path()->template;
$backend = Coap::upstream(Origin::fromString('https://example.org'), 'http://gateway:8080');
```

[RFC 8323 §§4 and 8.3–8.4](https://www.rfc-editor.org/rfc/rfc8323.html#section-4) maps coap+ws and coaps+ws to WS and WSS at exactly `/.well-known/coap` (default ports 80 and 443). Resource path and query travel inside CoAP. All profiles allow explicit ports.

The external server validates the [RFC 6455 §4](https://www.rfc-editor.org/rfc/rfc6455.html#section-4) HTTP/1.1 GET with Host, Upgrade, Connection, Sec-WebSocket-Key, Sec-WebSocket-Version 13 and an offer of `coap` in Sec-WebSocket-Protocol. Check browser Origin. Success uses 101, Upgrade, Connection, Sec-WebSocket-Accept and selection of `coap`. The server handles binary messages, initial CSM exchange, token negotiation, access control and size limits. Use WSS in production.
