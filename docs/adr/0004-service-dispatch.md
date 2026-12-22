# ADR 0004 — Origin-bound service dispatch

Accepted on 2026-12-21.

## Context

A service may consume a request body and return binary bytes. A static publication
plan cannot model that exchange. The first 23 reserved service namespaces include
external protocols. Reservation alone leaves registry coverage unchanged.

## Decision

Use an opt-in `ServiceResolver` alongside the exact-path `EndpointResolver`.
Keep WebFinger and document and redirect policies intact. Extend
`EndpointContext` with optional trailing headers and body. Existing calls keep
their meaning. Object serialization now includes both fields, which may contain
credentials. Never log the full context.

A trusted provider defines one template and its method, transport, body size,
status and response header policies. The resolver binds it to a normalized
scheme, host and effective port. Identical templates on one origin fail at
configuration time. For overlapping patterns the first match owns the request,
including method rejection. Configure disjoint patterns. The adapter can defer
reading until a match and supply at most the limit plus one byte.

Keep the prefix and literal segments exact. Split the raw path before decoding
parameters once. Apply a conservative ASCII unreserved subset and length bound
before provider validation. Reject residual percent signs and dot traversal.
See [RFC 8615 §3](https://www.rfc-editor.org/rfc/rfc8615.html#section-3) and
[RFC 3986 §§2.4 and 3.3](https://www.rfc-editor.org/rfc/rfc3986.html#section-2.4).

The application supplies bytes and permitted metadata. Core rejects invalid
responses as a unit and returns an empty 500 for handler failures. HTTP framing
belongs to the adapter. HEAD, 204, 205 and 304 suppress content. Method and size
errors return 405 with Allow and 413 respectively. See
[RFC 9110 §§6.4, 9.3.2 and 15](https://www.rfc-editor.org/rfc/rfc9110.html#section-6.4).

## Consequences

Symfony imports explicit templates from tagged providers selected per origin.
It passes the original path to Core independently of router parameters.
The CLI can delegate a reserved namespace to a fixed operator-selected HTTP(S)
origin. Proxy rules accept canonical paths only because servers may normalize
paths before routing. The backend must enforce protocol rules. Neither adapter
activates a provider by discovery alone. Authentication, protocol-specific
validation, streaming responses and non-HTTP transports remain outside this
contract.
