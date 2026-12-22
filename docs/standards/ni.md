# Named information

Path `/.well-known/ni/{algorithm}/{digest}` retrieves a public object by its digest.
The service is disabled by default and creates no static file.

[RFC 6920 §§3–4](https://www.rfc-editor.org/rfc/rfc6920.html#section-4)
maps a name to HTTP or HTTPS at `/.well-known/ni/{algorithm}/{digest}`.
Prefer HTTPS.
GET and HEAD are local policy. Other methods receive 405 and bodies receive 413.

```php
use Alianet\WellKnown\Http\{Ni, NiHandler, NiObject, Origin, ServiceResolver};

$handler = new class implements NiHandler {
    public function lookup(Origin $origin, string $algorithm, string $digest): NiObject|string|null
    {
        return $algorithm === 'sha-256' && $digest === 'f4OxZX_x_FO5LcGBSKHWXfwtSx-j1ncoSt3SABJtkGk'
            ? new NiObject('Hello World!', 'text/plain') : null;
    }
};
$resolver = new ServiceResolver(['https://data.example' => [new Ni($handler)]]);
```

Look up public data by trusted origin and both case-sensitive path segments.
Use lowercase IANA names for SHA-256 (also -128, -120, -96, -64, -32),
sha-384, sha-512 and sha3-224/256/384/512. BLAKE2 and K12 are unsupported.
Use full SHA-256 or stronger for security. Short prefixes can collide.
Use `Ni::digest($object)` for the canonical unpadded base64url SHA-256 digest.
An optional second argument selects a suite. Truncation keeps the leftmost bytes.

Return null for 404 or at most 1 MiB of raw bytes in NiObject. Limit reads
before construction. Binary application/octet-stream is the default.
UTF-8 text/plain is also supported. Never supply secrets. PEM private key
markers are rejected. A digest mismatch gives an empty 500 even on HEAD.
Query fields use tag=value pairs separated by & within 2048 bytes.
A single optional ct (bare MIME type, e.g. ct=text%2Fplain) must match
the returned type or the result is 406. Other attributes are ignored.

Return a local absolute path or HTTPS DNS URL for 307. Alternatively,
`new Ni('/objects')` appends both segments to a query-free base.
Request queries are never copied to Location. Clients must independently
check object integrity and media type, especially after redirects.
