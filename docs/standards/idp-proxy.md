# WebRTC identity provider proxy

Path `/.well-known/idp-proxy/{protocol}` is disabled by default.
[RFC 8827 §7.5](https://www.rfc-editor.org/rfc/rfc8827.html#section-7.5)
requires HTTPS. HTTP in development and testing is for local checks only.
The RFC specifies no HTTP method list, MIME type or entry document fields.
This profile uses GET and HEAD with `text/javascript`. No files are generated.

Omitting `protocols` selects only `default`. An explicit empty string selects
the trailing slash. Supply 1–64 unique case-sensitive names, each up to 255
ASCII letters, digits or `._~-` characters. A single dot, consecutive dots,
escapes, slashes and backslashes are rejected. This is a restricted subset
of opaque RFC protocols. Queries do not select scripts. Fragments stay local
to the browser. Never interpolate request data into executable code.

Implement `Alianet\WellKnown\Http\IdpProxyHandler` in the application.
Pass the trusted public origin and the raw path to the resolver.

```php
use Alianet\WellKnown\Http\{IdpProxy, ServiceResolver};

$resolver = new ServiceResolver([
    'https://idp.example' => IdpProxy::providers($handler, ['default', 'v2']),
]);
```

The handler receives only an Origin and a configured protocol. Return a
reviewed UTF-8 script of at most 1 MiB or null for 404. Core rejects blank
scripts, control characters except tab and line breaks, and PEM private key
markers with an empty 500. These checks cannot identify arbitrary secrets
or verify JavaScript. Responses use no-store and nosniff. HEAD omits the
body. Other methods get 405 and nonempty GET or HEAD requests get 413.
Unconfigured paths do not match. Enforce request limits before PHP too.

For a fixed 307 use `IdpProxy::providers('https://scripts.example/idp.js')`.
The original query and protocol are never appended. Only trusted HTTPS DNS
targets outside the well-known namespace are supported. Keep every hop on
HTTPS. Redirection changes the execution origin but preserves the original
IdP authority for assertions.

The application owns the browser API registration, authentication, consent,
and assertion generation and verification. Before issuing assertions the
proxy must check that it runs in the IdP origin
([RFC 8827 §§7–9](https://www.rfc-editor.org/rfc/rfc8827.html#section-9.4.1)).
