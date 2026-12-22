# Looking Glass v1

Path `/.well-known/looking-glass/v1/{command}` is disabled by default.
[RFC 8522 §§2–3, 6](https://www.rfc-editor.org/rfc/rfc8522.html#section-2)
defines stateless HTTPS GET calls. There is no index or static document.

Use a trusted origin, an undecoded path and the original query without `?`.

```php
use Alianet\WellKnown\Http\LookingGlass;
use Alianet\WellKnown\Http\ServiceResolver;

// $handler implements Alianet\WellKnown\Http\LookingGlassHandler.
$resolver = new ServiceResolver(['https://lg.example' => LookingGlass::providers($handler)]);
$result = $resolver->resolve($context);
```

The handler receives the origin, the lowercase command below and an array.
Append path arguments in order, as separate segments.

| Command | Path arguments |
| --- | --- |
| `ping`, `traceroute` | `host` (DNS name or literal IP) |
| `show/route`, `show/bgp` | `addr` (IP), optional integer `prefix` (0–32 or 0–128) |
| `show/bgp/neighbors` | `addr` (IP) |
| `show/bgp/summary`, `routers`, `cmd` | none |
| `routers/{number}` | integer `number` in place of the placeholder |

For example, GET `/.well-known/looking-glass/v1/show/route/2001:db8::/48?protocol=2,1`
selects `show/route`. No percent escapes in paths. Query keys and values
are case insensitive. The query limit is 1024 bytes. Defaults are protocol
`1,1` (AFI and optional SAFI), routerindex 0 unless router is named, runtime
30 seconds and format `text/plain` (a comma-separated preference list).
Router and vrf are simple ASCII names. Use only one router selector.
For router details, the path number alone selects the router and sets routerindex.
Numeric indices and runtime accept up to nine decimal digits. The random
token is discarded. Unknown and duplicate parameters are rejected.

Return a PHP array such as
`['status' => 'success', 'data' => ['performed_at' => '2026-01-01T10:11:12Z', 'runtime' => 0.1, 'output' => []]]`.
Success and fail require a UTC timestamp and nonnegative seconds (HTTP 200).
Include output and format where applicable. Successful organizational calls
also need a routers list of names, matching id and name for details, or
a commands list with command, description, href and arguments strings.
Errors require a safe message and may set code to 400, 500 (default), 502 or 504.
Core emits application/json, no-store and nosniff. Invalid results, PEM private
key markers and responses above 1 MiB yield a generic 500. HEAD invokes the
same handler and suppresses the body. Other methods yield 405 and bodies 413.

Passing a local path such as `/diagnostics` instead of a handler enables 307
to that base plus the version, operation, arguments and validated query.
Use only path segments of ASCII letters, digits, hyphens and underscores.
HTTP in development or testing is outside production compliance.

Core runs no commands and opens no network connections. Authorize each
operation, router, VRF, format and destination, including resolved addresses.
Use structured APIs, never shell interpolation. Enforce independent time and
output limits even when runtime is zero. Rate-limit callers and destinations,
redact secrets and return only public data. Restrict optional operations
as needed and advertise only actual capabilities. Core cannot verify router
state, output semantics or the completeness of the advertised list.
