# Change password discovery

Give password managers a predictable URL for starting an account password update. The redirect points to your application’s existing password change page.

Path `/.well-known/change-password`. **Core level L3**. Redirect publication is opt-in.

Configure the public origin and the redirect location when constructing the resolver below. The destination must be a safe root-relative path or an HTTPS URL.

## Development and testing

Use `http://localhost:8085` with the `development` or `testing` profile for local preview. Pass the same profile to each Core API in the workflow. See [publication profiles](../validation-profiles.md) for origin rules and diagnostics.

## Example HTTP response

```http
HTTP/1.1 302 Found
Location: /account/password
Cache-Control: no-store
```

## Specification and coverage

IANA provisionally registered `change-password` under W3C change control on
13 March 2023. The latest published W3C Working Draft reviewed is dated
3 June 2024. The IANA entry links to the Editor’s Draft. The two drafts
agree on the origin algorithm and recommended HTTP redirect codes.
The Editor’s Draft tracks status-code reliability as an open issue.
[Registry](https://www.iana.org/assignments/well-known-uris/well-known-uris.xhtml) ·
[Publication history](https://www.w3.org/standards/history/change-password-url/) ·
[Working Draft §3](https://www.w3.org/TR/2024/WD-change-password-url-20240603/#semantics) ·
[Editor’s Draft §3](https://w3c.github.io/webappsec-change-password-url/#semantics)

## Requirements and coverage

| Level | Requirement | Coverage |
| --- | --- | --- |
| MUST, client algorithm | Start from a potentially trustworthy tuple origin and preserve its scheme, host and port when constructing the discovery URL. | Core binds the exact discovery path to the configured origin tuple. Client trust evaluation is outside Core. |
| SHOULD, server | Return 302, 303 or 307 with a Location pointing to the actual change password page. | Core returns 302 with the configured Location for GET and HEAD. Other methods receive 405 with Allow. Tests verify status, headers and empty body. |
| MUST NOT, server | Host the actual password change page at the discovery URL. | Core serves only the redirect. Target validation rejects paths under `/.well-known`, including an absolute URL back to discovery. The deployer operates the destination page. |
| MAY, server | Use an HTML refresh when needed. | This option is outside the managed redirect mode. |
| MUST / SHOULD, client | Handle the recommended HTTP redirects and successful responses, and support HTML refresh as recommended. | Password manager navigation and status-code reliability probes belong to clients. |

The supported profile is **L3** for the public redirect. The draft specifies
no request query parameters or required response media type, caching policy
or CORS headers for the HTTP redirect. Core ignores the request query, emits
the configured Location verbatim, sends `Cache-Control: no-store`, and sets
no media type or CORS headers. These response choices apply in all profiles.

## Discovery URI and origin policy

The discovery URI is `<origin>/.well-known/change-password`. The client
uses the origin associated with the account or site and applies the Secure
Contexts trustworthiness algorithm before constructing this URI.
[Working Draft §3](https://www.w3.org/TR/2024/WD-change-password-url-20240603/#semantics) ·
[Secure Contexts §4.1](https://www.w3.org/TR/secure-contexts/#is-origin-trustworthy) ·
[WHATWG URL Standard](https://url.spec.whatwg.org/)

| Component | Discovery specification | Core publication policy |
| --- | --- | --- |
| Scheme | Preserve the scheme. HTTPS is potentially trustworthy. For HTTP, the trust algorithm includes loopback IPs and can include localhost names or origins explicitly trusted by a user agent. | Strict requires HTTPS even on loopback. Development and testing accept valid HTTP origins with an origin-policy warning, including preview hosts that a default client may decline. |
| Hostname type | Preserve the origin host. Web origins may use DNS names, IPv4 or IPv6. HTTP trust includes IPv4 loopback `127.0.0.0/8` and IPv6 loopback `::1`. Localhost name trust depends on the client’s name resolution behavior. | Core accepts ASCII DNS names including single-label local names, IPv4 and bracketed IPv6 in the allowed schemes. |
| Public domain | The draft imposes no public registrable domain requirement. The client must be able to reach and trust the origin. | Core performs no DNS, public suffix, ownership or reachability checks. |
| Effective port | Preserve the origin port. HTTP defaults to 80 and HTTPS to 443. Custom ports remain part of the origin. | Core accepts ports 1–65535 and treats explicit and omitted default ports as equivalent for routing. |
| Canonical representation | The URL Standard serializes the parsed origin with its canonical host and omits the default port. The discovery path contains exactly the two specified segments. | Core lowercases the scheme and host, omits the default port in canonical output, and normalizes IPv6 spelling for origin comparison. Core compares the path exactly and sends Location without URI normalization. |

| Mode | Strict | Development | Testing |
| --- | --- | --- | --- |
| Redirect | Valid HTTPS origin | Valid HTTPS or HTTP origin | Valid HTTPS or HTTP origin |
| External | Deployment-managed | Deployment-managed | Deployment-managed |
| Static file or dynamic document | Unavailable | Unavailable | Unavailable |

Every profile requires a syntactically valid origin. Redirect mode produces
an HTTP response and contributes no file to static generation. External mode
leaves the route and any files to the surrounding deployment. There is no
static payload or generated CLI server redirect for comparison with the HTTP
response.

Configure a safe root-relative Location or an absolute HTTPS URL with a DNS
hostname. Use a root-relative Location for a local HTTP preview. Core applies
the same destination restrictions across profiles, including rejection of
credentials, fragments, traversal, control characters and paths under
`/.well-known`. The client follows the redirect. Core never fetches the
destination.

## Configuration

See [redirect configuration](../authoring-schema.md#redirects) for array input and publication assessment.

Core opt-in example.

```php
use Alianet\WellKnown\Http\Endpoint;
use Alianet\WellKnown\Http\EndpointResolver;
use Alianet\WellKnown\Http\Route;

$resolver = new EndpointResolver([
    'https://accounts.example:8443' => [
        Endpoint::redirect(Route::ChangePassword, '/account/password'),
    ],
]);
```

Symfony example with the endpoint disabled.

```yaml
well_known:
    origin: 'https://accounts.example:8443'
    endpoints:
        change-password:
            enabled: false
            mode: redirect
            location: /account/password
```

Symfony also accepts an existing route name via `route` in place of
`location`. For an HTTP preview, pass `ValidationProfile::Development`
or `ValidationProfile::Testing` to Core’s redirect factory, or set
Symfony’s `validation_profile` to `development` or `testing`.

## Live deployment checks

Use a real browser or password manager to check whether it derives the
expected discovery URL from a saved sign-in origin and follows the redirect
to the correct account flow. Verify DNS and reachability, certificate trust
and hostname identity at the discovery origin and each HTTPS destination.
Check that the reverse proxy preserves the public origin and the exact
discovery path, and that unrelated paths return an appropriate failure
status for clients that probe status-code reliability. Verify that sign-in
and password changes work at the destination. Local preview exercises
routing and response construction. It cannot establish these client,
TLS or deployment properties.

## Related standards

[`security.txt`](security.txt.md), [`gpc.json`](gpc.json.md).
