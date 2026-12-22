# Domain control proofs for certificate authorities

Path `/.well-known/pki-validation/{filename}` serves a CA file for domain validation.
The service is disabled by default and creates no static file.

The [TLS Baseline Requirements
2.3.2](https://cabforum.org/working-groups/server/baseline-requirements/documents/CA-Browser-Forum-TLS-BR-2.3.2.pdf)
§3.2.2.4.18 replace the retired §3.2.2.4.6 cited by IANA. The file on the
authorization domain must contain the Request Token or Random Value. Retrieval
must end in 2xx. The entire value must stay out of the retrieval request.

Implement `Alianet\WellKnown\Http\PkiValidationHandler`. Look up the active
record by canonical origin and exact, case-sensitive filename. Return null for
a miss or expired record. Build the result from stored data, including its
original binding, so Core can detect a misrouted record.

```php
return new PkiProof($record->origin, $record->filename, $record->bytes, $record->token);
```

Register the handler only on the intended origin.

```php
$resolver = new ServiceResolver(['http://example.org' => [new PkiValidation($handler)]]);
```

Strict mode uses qualified DNS names with HTTP on 80 or HTTPS on 443.
Development and testing allow local origins and custom ports for simulation.
Pass the original path, query and headers. Core checks for token reflection
in the supplied values. The CA and operator must check the complete request,
including any redirects, before use.

## Local HTTP policy

The BR prescribe neither a specific HTTP verb nor a MIME type or filename
format. GET returns the exact bytes as text/plain with no-store and nosniff.
HEAD omits the body. Other methods return 405. Request bodies are refused.
Use 1–255 ASCII letters, digits, underscores, hyphens or dots, without a
leading dot, double dots, escapes or subdirectories. Proofs allow printable
ASCII and LF or CRLF up to 16 KiB. Supply a nonempty printable token without
spaces. Never supply secrets. The private key marker check is limited.

For a trusted redirect use `new PkiValidation('/proofs')` or an HTTPS DNS
base on port 443. Core appends the filename and drops the query. A CA may
follow HTTP 301, 302, 307 or 308 to HTTP(S) on authorized ports. Core emits
307. Isolate redirect destinations per domain. Verify CA support first.

The application owns authorization, exact CA formatting, uniqueness, expiry
and removal. A Random Value is unique per request and valid for at most 30
days, subject to shorter CA limits. Multi-perspective corroboration and
issuance belong to the CA. No wildcard validation, IP validation, filesystem
lookup or static generation is provided. Keep external directories operator-owned.
