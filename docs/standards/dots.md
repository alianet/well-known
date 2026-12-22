# DOTS signal channel

[RFC 9132 §4.2](https://www.rfc-editor.org/rfc/rfc9132.html#section-4.2)
defines a CoAP namespace for requesting DDoS mitigation. The permanent
registration covers the prefix `/.well-known/dots`. Core exposes the operation
template through `Alianet\WellKnown\Http\Dots::path()`. It matches the
operation segment only. The external server processes additional Uri-Path
options and checks the payload.

| Operation | CoAP methods | Selected requirements |
| --- | --- | --- |
| `mitigate` | PUT, GET, DELETE | PUT and DELETE require `cuid` and `mid` in the path. GET requires `cuid`. A mitigation request needs a nonzero `lifetime` and at least one of `target-prefix`, `target-fqdn`, `target-uri` or `alias-name`. Efficacy updates require `attack-status`. |
| `config` | GET, PUT, DELETE | PUT requires a monotonically increasing `sid` and at least one session parameter from §4.5.2. DELETE can omit it on bootstrap or reboot. |
| `hb` | PUT | Include `peer-hb-status` and omit `cuid`, `cdid` and `mid`. |

DOTS objects use `application/dots+cbor` (CoAP Content-Format 271).
See [§§4.4–4.7](https://www.rfc-editor.org/rfc/rfc9132.html#section-4.4)
for message rules and [erratum 7058](https://www.rfc-editor.org/errata/eid7058)
for the scope of conflict information in the YANG model.

Publication is disabled. Omit `dots` from document configuration.
Core rejects HTTP service definitions for the entire namespace. No profile
enables a file, redirect or HTTP route. The operator must supply a separate
CoAP service and verify (D)TLS, mutual authentication, client authorization,
CBOR validation, session state and mitigation behavior there.
