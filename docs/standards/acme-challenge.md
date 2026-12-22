# ACME HTTP-01

Path `/.well-known/acme-challenge/{token}` serves a short-lived key authorization supplied by the ACME client.

[RFC 8555 §§8.1 and 8.3](https://www.rfc-editor.org/rfc/rfc8555.html#section-8.3)
starts validation with GET over HTTP on TCP port 80. HEAD returns the same
status and headers without a body. Other methods receive 405. No request
body is accepted. No publication is enabled by default.

Implement `Alianet\WellKnown\Http\AcmeChallengeStore::lookup(Origin $origin, string $token): ?string`.
Index active authorizations by both `$origin->key()` and the case-sensitive
token. Return null for missing or expired entries (404). Never derive an
answer from the request. Pass the stored ASCII token, a dot and the unpadded
base64url SHA-256 JWK thumbprint (43 characters), without a newline.

```php
use Alianet\WellKnown\Http\AcmeChallenge;
use Alianet\WellKnown\Http\ServiceResolver;

$resolver = new ServiceResolver(['http://example.org' => [new AcmeChallenge($store)]]);
$result = $resolver->resolve($context);
```

Map unmatched requests to 404. Core accepts 22–255 literal base64url token
characters as a local bound and at most 299 response bytes. It checks syntax,
not the issuer's 128 bits of entropy or account ownership. Invalid store
output or exceptions yield an empty 500. Responses use no-store and successful
lookups use application/octet-stream as in the RFC example.

For delegation use `AcmeChallenge::redirect('http://example.org', 'https://validation.example.org')`
in the resolver. The temporary redirect preserves the token path and drops
the query. Use a separate trusted destination per tenant. Check for loops.
The CA should follow redirects. Order processing, provisioning, removal after
validation, key management and port reachability belong to the operator.
Exclude the namespace from access logs, tracing and response capture.
There is no static file or generator cleanup for this service.
