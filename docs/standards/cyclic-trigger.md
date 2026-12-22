# Cyclic trigger

Path `/.well-known/cyclic-trigger/go` accepts POST with exactly `{}` as
`application/json`. Disabled by default. No static file is generated.

The [SmartStandards contract](https://github.com/SmartStandards/.well-known.cyclic-trigger)
offers an application a chance to run work.

```php
use Alianet\WellKnown\Http\CyclicTrigger;
use Alianet\WellKnown\Http\ServiceResolver;

$resolver = new ServiceResolver(['https://jobs.example' => [new CyclicTrigger($handler)]]);
```

Implement `Alianet\WellKnown\Http\CyclicTriggerHandler::trigger(string $origin): void`.
The origin includes the normalized host and port. Return normally even when
there is no work. Throw to signal failure. Authenticate callers before dispatch,
use TLS, rate-limit requests and guard against overlapping jobs in the application.

Send POST to `/.well-known/cyclic-trigger/go` with exactly `{}` and no query.
Core requires one application/json Content-Type (optional UTF-8 charset).
Success returns HTTP 200 and `{}`. Invalid input and application failures
return HTTP 200 with a fixed JSON `fault` string. The resolver rejects other
methods with 405 and bodies over 1024 bytes with 413 before dispatch.
No scheduler, static output or redirect is provided.
