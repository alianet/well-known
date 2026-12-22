# Authoring schema

`Alianet\WellKnown\Configuration\AuthoringSchema::load()` loads packaged metadata from disk. It requires no network access or framework.

- `fields(Standard::MtaSts)` returns a Draft 2020-12 schema for normalized authoring fields. Required keys are listed in `required`. Nested objects, lists, enums and structural alternatives use the corresponding JSON Schema keywords.
- `catalog()` returns the versioned metadata envelope. Each concrete resource reports its managed modes, reference, authoring status and field schema where applicable. Use `document` entries for editable fields. For `adapter-options` entries, use the HTTP adapter's configuration metadata. `catalog-only` entries have no editable publication settings. Registry entries outside the concrete catalog remain catalog-only.
- `staticConfiguration(Standard::cases())` returns the Draft 2020-12 schema for Core's flat static config, which the CLI also reads. Select a subset of standards to produce a narrower editor schema.
- `disabledEndpoint()` returns the starter settings. Defaults in exported schemas are annotations. Loading, validating or exporting a schema has no publication side effects.

```php
use Alianet\WellKnown\Configuration\AuthoringSchema;

$catalog = AuthoringSchema::load()->catalog();
echo json_encode($catalog, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), "\n";
```

This format describes input authors edit. For example, users configure `homeserver` for Matrix client discovery, while the rendered document contains `m.homeserver`. A wire reader needs its own contract.

## Assessment

Schema validity describes the editor-level shape. Use `Standard::validate()` for document validation or [publication assessment](publication-assessment.md) for the chosen origin, mode, profile and clock. The assessment independently reports strict local checks and leaves deployment readiness unevaluated. For example, an OAuth identifier with a path can pass the schema and still require dynamic publication, and a syntactically valid expiration string can be expired at evaluation time.

The same editor shape applies to `strict`, `development` and `testing`. Core uses the selected profile to evaluate transport and host rules. It enforces cross-field requirements, origin binding, private key restrictions, byte limits and redirect safety at runtime. PHP array normalization can collapse empty JSON objects and arrays to the same value and coerce numeric keys. The editor schema presents the intended JSON authoring shape.

Active static endpoints reject unknown document keys, including within closed nested objects. Core ignores document fields on disabled endpoints after checking the ID, enabled flag and static mode. The static export leaves those fields unrestricted until the endpoint is enabled. The strict profile is the default, and the CLI chooses the profile separately from the configuration file.

Apple merchant proofs use the original issued text in `content`. The `writeOnly` and `x-sensitive` annotations flag fields an editor should exclude from previews, logs and examples. Store or transfer actual proof values only through a workflow intended for that data. Metadata contains no issued proofs.

## Versioning

The envelope's `version` and the static schema's `x-authoring-version` identify the schema contract. Version 1 consumers should tolerate additive metadata keys and newly supported resource IDs. Property ordering is deterministic for the same package build and selected standard order. Consumers should compare resources by exact ID and avoid relying on field order.

A change to the meaning or structure of the envelope requires a new major schema version. Field corrections and new supported fields can change an individual schema within that version as the underlying package evolves. Pin the Core package version when reproducible IDE validation is needed, regenerate exports on upgrade and reassess existing configurations. Older editors can continue using their pinned export. Treat exported data as metadata and never execute input based on a schema annotation.

## Redirects

Use `AuthoringSchema::load()->configuration(Standard::cases())` for documents
and redirects together, or pass `[]` for redirects alone. The static export
still covers only the selected documents. In the catalog, `routeSettings`
describes the entire redirect entry. WebFinger has
`requiresApplicationService: true` and requires an application provider.

```php
use Alianet\WellKnown\Document\Configuration;
use Alianet\WellKnown\Publication\AssessmentStatus;

$config = Configuration::fromArray(['endpoints' => [
    'caldav' => ['enabled' => true, 'mode' => 'redirect', 'location' => '/dav'],
    'carddav' => ['enabled' => false],
    'change-password' => ['enabled' => false, 'mode' => 'redirect', 'location' => '/account/password'],
]]);

foreach ($config->routes as $id => $entry) {
    $assessment = $entry->assess('https://calendar.example');
    if ($assessment->publication === AssessmentStatus::Accepted) {
        $methods = $entry->policy->methods;
        $status = $entry->policy->successStatus;
        $destination = $entry->location;
    }
}
```

Omitting `enabled` disables the route. An active redirect requires both
`mode: redirect` and `location`. Core checks supplied targets even when
disabled. Use a safe root-relative path or an HTTPS DNS URL up to 2048 bytes.
Core rejects credentials, control characters, discovery loops and unknown
settings. Pass the selected validation profile as the second argument to
`assess()`. The default is strict. Static generation ignores redirects.

Catch `Alianet\WellKnown\Configuration\InvalidRouteConfiguration` and read
`$error->issue->code` and `$error->issue->path`. A `webfinger` entry always
raises `application_service_required`. See [WebFinger](standards/webfinger.md)
for provider registration.
