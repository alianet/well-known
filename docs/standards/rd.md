# CoRE Resource Directory simple registration

An external CoAP directory owns this resource. Core enables nothing by default.

```php
use Alianet\WellKnown\Http\Rd;

$path = Rd::path()->template; // /.well-known/rd
$uriTemplate = Rd::URI_TEMPLATE; // /.well-known/rd{?ep,d,lt,extra-attrs*}
```

Omit `rd` from Core document and redirect configuration. The Symfony bundle
can record external ownership. All profiles reject HTTP service definitions
under this suffix. [RFC 9176 §4](https://www.rfc-editor.org/rfc/rfc9176.html#section-4)
excludes simple registration from HTTP. The HTTP example in §5 uses a
separately discovered registration interface.

## Check the external service

[Simple registration (§5.1)](https://www.rfc-editor.org/rfc/rfc9176.html#section-5.1)
uses an empty CoAP POST, for example `/.well-known/rd?ep=node1&lt=600`.
There is no request body media type. The directory derives the base URI
from the sender. The `base` parameter is forbidden.

- Supply a unique endpoint name (`ep`) within its sector unless the directory
  assigns the only authorized name. The sector (`d`) is optional. Each name
  allows up to 63 UTF-8 bytes and excludes U+0000–001F and U+007F–009F.
- Optional lifetime `lt` ranges from 1 to 4294967295 seconds. The recommended
  default is 90000. Extra attributes follow §5.

The endpoint must serve GET `/.well-known/core`. Check for 2.05 Content
with Limited Link Format (`application/link-format`, Content-Format 40)
there, then 2.04 Changed on the POST. The directory may reuse a fresh
discovery response. It must delete expired registrations.

The external operator handles authentication, sender verification before
disclosing protected links, caching, refresh and expiry. See §§5.1 and 8
for security considerations. Core sends no requests and validates no CoAP traffic.
