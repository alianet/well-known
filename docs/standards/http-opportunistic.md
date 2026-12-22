# HTTP opportunistic encryption

[RFC 8164 §2.3](https://www.rfc-editor.org/rfc/rfc8164.html#section-2.3) is
[Historic](https://datatracker.ietf.org/doc/status-change-http-experiments-to-historic/).
IANA marks this registration obsoleted. Use it only for legacy deployments.
Validation reports `deprecated_registration` and allows publication.

```json
{
  "endpoints": {
    "http-opportunistic": {
      "enabled": false,
      "origins": ["http://example.com", "http://example.net:8080"]
    }
  }
}
```

Replace the example origins before enabling. Use the logical HTTP origin for
both static generation and dynamic routing. Each publication must include its
own origin. Listing another host grants no authority to serve it. The response
is a bare JSON array in input order. Core lowercases hosts, normalizes IPv6
and omits port 80. It rejects empty lists, duplicates after normalization,
paths (including a trailing slash), user information, queries, fragments,
HTTPS and internationalized names. The ASCII subset avoids emitting A-labels
where [RFC 6454 §6.1](https://www.rfc-editor.org/rfc/rfc6454.html#section-6.1)
requires Unicode. Uniqueness and the 256 KiB output limit are local policy.

Serve GET `/.well-known/http-opportunistic` with 200, `application/json` and
`Cache-Control: public, max-age=300`. HEAD omits the body. Other methods return 405.
Enforce these policies on static servers too. The alternative service must
authenticate the connection for the requested origin over TLS while preserving
the HTTP scheme. Configure Alt-Svc, certificates and trusted proxy handling
separately. Clients must check freshness and discard cached responses acquired
or revalidated over unauthenticated connections. This mechanism is vulnerable
to active attacks.
