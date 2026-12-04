# Publication assessment

Use `PublicationAssessor` to check a candidate before publishing. Pass the
configured public origin exactly as written, the intended mode and the
validation profile. An optional `DateTimeImmutable` fixes the evaluation
time for time-sensitive documents.

```php
use Alianet\WellKnown\Capability\PublicationMode;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Publication\PublicationAssessor;

$origin = 'https://auth.example.com';
$document = Standard::OAuthResource->provide(['resource' => $origin . '/Tenant/']);
$static = PublicationAssessor::document($document, $origin);
$dynamic = PublicationAssessor::document($document, $origin, PublicationMode::Dynamic);
```

Both assessments accept the document and its origin. Static publication
returns `unsupported` with `unsupported_static_path` because the static
planner only serves the base path for this profile. Dynamic publication
accepts the document at `/.well-known/oauth-protected-resource/Tenant`.
The rendered resource identifier retains its trailing slash and exact spelling.

| Result property | What it evaluates |
| --- | --- |
| `document` | Authoring and field rules under the selected profile. |
| `origin` | Origin syntax and the resource's transport and host policy. Binding of exact protocol identifiers is checked as part of publication. |
| `publication` | Local eligibility for the selected mode, including identifier binding or redirect target checks. `path` is the accepted URI path when available. |
| `strictLocalChecks` | Whether the evaluated local rules succeeded without diagnostics. A preview exception or advisory warning makes this check fail, even when publication is accepted. |
| `deploymentReadiness` | Always `not_evaluated`. |

Diagnostics carry a severity, code, field path, message and specification
reference. `invalid` indicates a failed rule. `unsupported` indicates a
mode or path the publisher cannot serve. `not_evaluated` indicates a check
outside the input or assessment scope. Without an origin, document assessment
checks fields and reports applicable field warnings. Contextual checks and
the publication path require an origin. Rendering without an origin also
applies field rules only.

Use `PublicationAssessor::route()` for provider-backed WebFinger and
redirects. Pass the redirect target as `location`. The route assessment has
no document result. Matrix client and federation routes render actual
documents. Assess those documents in `PublicationMode::Dynamic` using the
same homeserver, optional identity server or federation server that the
publisher uses.

Assessments perform no file writes, provider lookups or network requests.
Managed resources can pass local assessment while DNS, TLS, the WebFinger
provider, static target ownership, wire behavior or live identity binding
still require verification. The assessment does not enable a resource or
change its configured mode.
