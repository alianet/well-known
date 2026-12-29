# Unreleased Wire scope

This supplements the released [0.2.0 publication matrix](release-scope-0.2.0.md).
No publication level, IANA coverage count or C0 consumer classification changes.
Wire supplies bounded offline parsing and metadata for callers; fetching,
authorization, freshness, trust and complete protocol validation remain outside
that scope. All publication resources remain disabled until explicitly enabled.

| Surface | Implemented scope | Boundary |
| --- | --- | --- |
| Generic JSON | Lossless tree, exact number lexemes, source locations, duplicate decoded member rejection | Unknown data remains untrusted; no document semantics or secret-free guarantee. |
| JSON documents | 25 profiles enumerated in the [Wire matrix](wire.md#json-document-profiles) | No network dereferencing, linked protocol implementation or authorization. |
| OAuth server, protected resource and OpenID discovery | Publication and Wire validate one RFC 6749 §3.3 token per `scopes_supported` entry in every profile. | The provider selects advertised scopes and enforces access. |
| Text | 11 profiles enumerated in the [text matrix](wire.md#text-files) | OpenPGP framing is not signature verification; Contact syntax does not authorize active links. |
| Opaque files | Explicit byte retention, including three document profiles without a structured reader | No format, proof or signature verification. |
| GET headers | All 39 document standards; required/recommended/optional field, parameter and directive rules | Successful final document GET only; caller parses HTTP syntax and resolves duplicates. No service, HEAD, OPTIONS, redirect or error-response qualification. |
| Header values | Single alternatives or all required tokens; exact or ASCII-insensitive comparison | No implicit splitting, unquoting, wildcard authorization or URI normalization. |
| Identity | Exact expected issuer/resource/DID comparison | Caller supplies expected identity; a match conveys no trust. |
| JWKS | Raw tree plus structurally assessed public candidates, skipping unsupported/incomplete keys with warnings | Empty assessment is allowed; raw keys are not assessed candidates. Recognized secrets invalidate the whole document. No cryptographic validation or key selection. |
| Multikey | 23 public codecs: 22 fixed formats plus bounded RSA DER, [explicit size/source matrix](wire.md#multikey-format-scope) | Cryptid shares use the documented raw KeyData profile; no container, point validity or cryptographic suitability checks. |
| DID | Absolute DID URL method/reference roles; distinct absolute URI services; uniqueness/conflict rules; DNS-only did:web IDs with safe encoded ports and segments | Relative identifiers unsupported. Local DNS permitted only in Development/Testing; IP authorities rejected in every profile. No resolver or JSON-LD expansion. |
| WebAuthn | Required string list; lexically unsupported URI strings skipped with warnings | No WHATWG URL algorithm, registrable-domain quotas, RP ID comparison or Related Origins authorization. |
| GPC | Independent nullable support and original calendar-valid date/date-time assessment | Unknown values warn; raw members remain. Leap seconds and year 0000 are outside the date profile. |
| Terraform | Versioned service-map references and conditional login.v1 authz_code endpoints; future families/grants retained with scope warnings | No Module/Provider Registry API or future grant semantics. Publication authors authz_code only. |
| Limits | Input bytes, JSON depth/elements, physical text lines, shared base58 work; no model after a failed assessment | No independent line-length ceiling; line_bytes_limit is reserved. Limits are local policy, not protocol maxima. |
| Context | Wire version 1; optional informational time/revision; byte limit precedes unsupported version | Metadata does not establish freshness, choose a specification or negotiate a protocol. |
| Diagnostics | Fixed known-field messages; explicit safe scalar export; hidden model debug state and rejected serialization | var_export, reflection, casts, accessors and custom logging normalizers can expose data. |

See [public API and migration notes](public-api.md#unreleased-wire-api),
[capabilities](capabilities.md), [Wire examples](wire.md) and
the [changelog](../CHANGELOG.md#unreleased). Authoring schemas and disabled
templates describe publication; the reader's deliberately broader interpretation
does not expand their accepted fields or activation defaults.
