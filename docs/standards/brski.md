# Device bootstrapping with BRSKI

Path `/.well-known/brski/{operation}` routes device onboarding requests to an application that makes voucher decisions.

Disabled by default. Implement `Alianet\WellKnown\Http\BrskiHandler` and register
only trusted handlers on the corresponding origin.

```php
use Alianet\WellKnown\Http\Brski;
use Alianet\WellKnown\Http\ServiceResolver;

$resolver = new ServiceResolver(['https://registrar.example' => Brski::providers($handler)]);
```

[Registry](https://www.iana.org/assignments/brski-parameters/),
[RFC 8995 §§5.2–5.9](https://www.rfc-editor.org/rfc/rfc8995.html#section-5)
and [BRSKI-PRM draft 23 §7](https://www.ietf.org/archive/id/draft-ietf-anima-brski-prm-23.html#section-7)
define the operations below. All types have the `application/` prefix.
POST is required except for wrappedcacerts (GET, also HEAD without response bytes).

| Operation | Request | 200 response |
| --- | --- | --- |
| requestvoucher | voucher-cms+json or voucher-jws+json | same as request |
| voucher_status, enrollstatus | json or jose+json | empty |
| requestauditlog | voucher-cms+json | json |
| requestenroll | jose+json | pkcs7-mime; smime-type=certs-only |
| wrappedcacerts | empty | jose+json |
| tpvr | json | voucher-jws+json |
| tper | json | jose+json |
| svr | voucher-jws+json | jose+json |
| scac | jose+json | empty |
| ser | pkcs7-mime; smime-type=certs-only | jose+json |
| qps | jose+json | jose+json |

Map unmatched paths to 404. Core returns 405 with Allow, 413 above 1 MiB
(zero bytes for GET/HEAD), 415 for unsupported Content-Type and 400 for
invalid envelopes. Use the exact types above. JSON objects have depth limit
64. Plain telemetry requires unsigned integer version and boolean status,
with optional string reason and object reason-context
([erratum 6834](https://www.rfc-editor.org/errata/eid6834)). The tpvr
trigger needs base64 agent-provided-proximity-registrar-cert and agent-signed-data.
Use enroll-type enroll-generic-cert for tper.

Return an EndpointResult with status 200 and body only. Core assigns the
media type and no-store, limits responses to 1 MiB and rejects obvious PEM
private key markers. For a pending voucher return 202 with only
`['Retry-After' => ['30']]` (1–60 seconds). Errors use generic text.
This profile uses inline audit logs, empty acknowledgements and a limited
set of error codes. It omits audit URL creation and optional diagnostic bodies.

Enforce TLS, client identity, authorization per role, Accept negotiation,
signature and certificate checks, signed fields, freshness, audit and
redaction in the deployment and handler. Verify the pledge assertion,
nonce, serial number and proximity registrar certificate in the signed
request (§5.2). Validate registrar fields separately (§5.5). Build audit
logs with version, events and truncation (§5.8). Record whether the TLS
client certificate matched for enrollstatus (§5.9.4). CMS and PKCS#7 are opaque bytes.
JSON shape checks do not verify JWS. Never log the request or forward untrusted
identity headers. Strict requires HTTPS. Local development and testing can
use HTTP. Apply limits before buffering. No static file is generated.

For pledge delegation register only `Brski::redirect($origin, $httpsOrigin)`.
It emits 307 for requestvoucher only, preserving POST and dropping the query.
Trust the destination with the body and prevent further redirects (§5.6).
