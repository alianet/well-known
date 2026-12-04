# Resource capabilities

Use the concrete catalog to inspect what Core can publish. Looking up metadata leaves publication disabled until an application configures and enables it.

```php
use Alianet\WellKnown\Capability\ResourceCatalog;
use Alianet\WellKnown\Registry\Registry;

$matrixClient = ResourceCatalog::get('matrix/client');
$registration = $matrixClient?->registrationSuffix;
$entry = $registration === null ? null : Registry::default()->get($registration);

$jwks = ResourceCatalog::get('jwks.json');
$modes = $jwks?->publicationModes(); // Static and Dynamic
$methods = $jwks?->httpMethods(); // GET and HEAD
```

Lookups are case-sensitive. `ResourceCatalog::all()` lists descriptors in concrete ID order. `get()` returns null for unknown IDs, including registry-only entries such as `matrix`. `basePath` is the root path. For path-bearing OAuth or OpenID discovery, use the linked `Standard::publicationPath()` with the document, configured origin and validation profile. The capability's managed modes describe the available workflows. Static generation supports root identifiers for these protocols.

For an origin-only policy check, pass a parsed `Origin` to `publicationOriginIssue()`. A null result means the origin policy produced no issue. Check the managed modes first, since the historical L0 record has no publication policy. Use [publication assessment](publication-assessment.md) to check a document or route for a specific mode. See the [validation profiles](validation-profiles.md) and [authority and compatibility decision](adr/0002-resource-capabilities.md).

The standalone CLI offers both namespaces.

```sh
well-known describe matrix --format=json
well-known describe matrix/client --capability --format=json
```
