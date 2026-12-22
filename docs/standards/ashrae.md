# BACnet/WS discovery

Path `/.well-known/ashrae` identifies an external BACnet/WS discovery service. The response format is not validated.

[ASHRAE 135-2012 Addendum am, W.2 and W.41.1](https://bacnet.org/wp-content/uploads/sites/4/2022/08/Add-135-2012am.pdf#page=15)
defines one exact path. The external server must allow unauthenticated GET over
HTTP or HTTPS on the scheme's default port and accept any client certificate
for HTTPS discovery. Keep access controls for the discovered services separate.

Return `text/plain` with one [RFC 5988 §5](https://www.rfc-editor.org/rfc/rfc5988#section-5)
link per line. Include at least one link with
`rel="http://bacnet.org/csml/rel#server-root"` and one for each server device.
Other relations are allowed. Server roots may use other paths.
Multiple devices can share an HTTP port but need separate HTTPS ports.

Core enables nothing by default. Use `Ashrae::path()` for exact matching and
`ResourceCatalog::get('ashrae')->publicationOriginIssue($origin, $profile)`
with a parsed Origin. A nondefault public port is an error in strict mode
and a warning in development and testing. An internal upstream can use another port.
Core serves no methods, writes no files and performs no network checks.
The operator owns response limits, link safety, TLS and protection of secrets.
