# EAP authentication over CoAP

An external CoAP authenticator owns `/.well-known/coap-eap`. The catalog
entry is disabled by default. Read its exact path and payload type offline.

```php
use Alianet\WellKnown\Http\CoapEap;

$path = CoapEap::path()->template;
$type = CoapEap::MEDIA_TYPE;
```

Omit this ID from Core document and redirect configuration. All profiles
reject managed files and HTTP service definitions. There is no HTTP method,
upstream or authoring field. Use the bundle's external marker for inventory.

[RFC 9820 §§3.2, 3.5.3 and 4](https://www.rfc-editor.org/rfc/rfc9820.html#section-3.2)
defines the initial CoAP POST with No-Response. Its payload is a relative URI
for the next request, such as `/a/eap/1`. The authenticator then becomes the
client. [Sections 9.3–9.6](https://www.rfc-editor.org/rfc/rfc9820.html#section-9.3)
register `application/coap-eap` (CoAP Content-Format 269) with no required
media type parameters.

Verify the trigger on the CoAP network. The authenticator must silently
discard repeat triggers during authentication with the same peer. It owns
payload limits, peer isolation, EAP, CBOR and OSCORE processing. Core
does not inspect packets or verify successful authentication.
