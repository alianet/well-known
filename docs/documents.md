# Documents

Core provides authoring and rendering for the document resources in the
[supported URI catalog](../README.md#supported-well-known-uris). Start with an
individual [standard guide](standards/README.md) for field and deployment
examples. The [offline registry](registry.md) describes registrations and
vendor extensions independently of publication support.

## PHP configuration and rendering

The default configuration is an empty array. Supply an `endpoints` map keyed
by the exact ID of a document type to configure documents. The optional
`mode` key defaults to `static`. Only a literal `enabled => true` creates a
document. Fields on disabled endpoints are ignored. Unknown endpoint IDs,
invalid flags, and unsupported modes are configuration errors.

```php
use Alianet\WellKnown\Document\Configuration;
use Alianet\WellKnown\Document\Standard;

$config = Configuration::fromArray([
    'endpoints' => [
        'gpc.json' => ['enabled' => false],
    ],
]);
```

With a complete, explicitly enabled configuration, retrieve the immutable
document from `$config->documents[$standard->id()]`, where `$standard` is a
`Standard` enum case. Call `validate($document)` to check the document, then
`render($document)` to get its media type and body. For tests or reproducible
runs, both methods on `Standard` accept an optional `DateTimeImmutable`
reference time for the security.txt expiration check.

`Standard` implements `EndpointDefinition`, `DocumentProvider`, `Validator`
and `Renderer`. A document snapshots PHP array data and detaches references.
Input is limited to arrays and scalar values, plus null. Validation rejects
unknown document fields and reports the first error with a stable code,
severity, dot-delimited field path, message and specification link. Warnings
on valid documents are non-blocking. Rendering runs the same checks and throws
`InvalidDocument` with the corresponding issue on an error.

Files under `tests/Fixtures/documents/` record exact output bytes.
`DocumentFixtures` supplies valid and invalid PHP input. These fixtures
belong to the test suite. For deployment, provide the real values for the
specific origin in its own configuration.

Pass the configuration to the [static publishing API](static-publishing.md)
to build a publication plan for one trusted origin. The endpoint metadata
describes the path and media type. Cache and CORS policy belong to the serving
environment.

See [publication origin and validation profiles](validation-profiles.md) for
origin-aware validation of enabled documents.
