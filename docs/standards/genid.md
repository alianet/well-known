# RDF Skolem IRIs

Path `/.well-known/genid/{id}` resolves a public identifier minted for an RDF blank node.
The service is disabled by default and creates no static file.

[RDF 1.1 Concepts §3.5](https://www.w3.org/TR/rdf11-concepts/#section-skolemization)
recommends fresh globally unique IRIs and the `/.well-known/genid/` prefix
for external recognition. Your application mints and persists the mapping.
Avoid reusing local blank node labels. RDF defines no HTTP retrieval method,
required representation or fields. Core supports HTTP and HTTPS in all profiles.

## Application lookup

```php
use Alianet\WellKnown\Http\{Genid, GenidDescription, GenidHandler, Origin, ServiceResolver};

$handler = new class implements GenidHandler {
    public function lookup(Origin $origin, string $id): GenidDescription|string|null
    {
        return match ([$origin->canonical(), $id]) {
            ['https://data.example', 'node'] => new GenidDescription(
                '<https://data.example/.well-known/genid/node> <https://schema.org/name> "Lake" .'
            ),
            ['https://data.example', 'other'] => '/rdf/other',
            default => null,
        };
    }
};
$resolver = new ServiceResolver(['https://data.example' => [new Genid($handler)]]);
```

Pass a trusted origin and the raw path to the resolver. Use one case-sensitive
ASCII segment of 1–255 characters. Start with a letter, digit, underscore
or hyphen. Subsequent characters may also include dots and tildes. Consecutive
dots and encoded aliases are excluded. The query never selects a resource.

GET returns 200 with Turtle by default. The other allowed types are
`application/ld+json`, `application/n-triples` and `application/rdf+xml`.
Supply nonempty UTF-8 of at most 1 MiB. Core rejects control characters
except tab, CR and LF, and PEM private key markers. The application must
check RDF syntax and ensure all content is public. HEAD omits the body.
Other methods return 405. A request body on GET or HEAD returns 413.
A missing lookup returns 404. Handler failures produce an empty 500.

A string result sends 303 to a checked local path or HTTPS DNS URL.
For delegation of every ID use `new Genid('/rdf')`. Core appends the ID
to the query-free base, checks the final destination and drops the incoming
query. Targets under `/.well-known/` are forbidden. The destination handles
unknown IDs in this mode. Use a handler for a local 404 before redirecting.
