# Thread

[IANA](https://www.iana.org/assignments/well-known-uris/well-known-uris.xhtml)
registers `thread` permanently. The [Thread Group](https://www.threadgroup.org/support#specifications)
offers Thread 1.4.1 through a [request form](https://threadgroup.org/ThreadSpec).
The full specification and errata were unavailable for review on 2026-12-22.
No transport, methods, media type or required fields are inferred from the registration.

```php
use Alianet\WellKnown\Http\Thread;

$path = Thread::path()->template; // /.well-known/thread
```

Disabled by default. Keep the document configuration empty for this resource.
Core rejects local documents and HTTP providers. Declare external ownership
in the adapter. The format is not validated. The operator must verify the
protocol version, access controls, payload limits and behavior of the external
service. The fixed path does not cover child resources.
