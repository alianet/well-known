# Core-only security.txt quick start

Install the library in your project with Composer:

```sh
composer require alianet/well-known
```

Use PHP ^8.3 with ext-date/filter/hash/json/pcre/random. Save the following as
`security.php` beside the consumer's `vendor` directory, then run `php security.php`.
It uses synthetic example.com contacts and writes only to stdout. Replace the
contact, origin and expiry with reviewed deployment values before publication.
The relative expiry makes this demonstration runnable; production expiry must be
explicitly reviewed and rotated, rather than silently extended on each request.

```php
<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use Alianet\WellKnown\Document\Configuration;
use Alianet\WellKnown\Document\Standard;
use Alianet\WellKnown\Document\ValidationProfile;
use Alianet\WellKnown\Http\Endpoint;
use Alianet\WellKnown\Http\EndpointContext;
use Alianet\WellKnown\Http\EndpointResolver;
use Alianet\WellKnown\StaticPublishing\PublicationPlan;

$now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
$origin = 'https://example.com'; // Trusted deployment configuration, never raw Host.
$profile = ValidationProfile::Strict;
$fields = [
    'contact' => ['mailto:security@example.com'],
    'expires' => $now->modify('+30 days')->format('Y-m-d\TH:i:s\Z'),
    'canonical' => [$origin . '/.well-known/security.txt'],
];
$config = Configuration::fromArray(['endpoints' => [
    'security.txt' => ['enabled' => true, 'mode' => 'static'] + $fields,
]]);
$plan = PublicationPlan::fromConfiguration($config, $origin, now: $now, profile: $profile);
$document = Standard::Security->provide($fields);
$resolver = new EndpointResolver([
    $origin => [Endpoint::discovery($document, $origin, $profile, now: $now)],
]);
$result = $resolver->resolve(new EndpointContext($origin, 'GET', '/.well-known/security.txt'), now: $now);
if ($result === null || $result->statusCode !== 200) {
    throw new RuntimeException('Expected a security.txt response.');
}
echo $result->body;
```

The plan contains static bytes and response policies; it writes nothing itself.
Use the [generator workflow](static-publishing.md) with trusted cooperative roots,
ancestors and private state outside web serving. Apply the plan's HTTP policies
in the web server and rotate static files before expiry. Dynamic delivery returns
503 at expiry; reload persistent resolvers after changing configuration.

For preview, set `$origin = 'http://localhost:8085'` and select
`ValidationProfile::Development` or `ValidationProfile::Testing`; the Canonical
value follows the origin. Pass the same profile throughout. Strict is the
production default. Preview relaxes designated transport rules, with warnings;
structural checks and expiry remain enforced. See [profiles](validation-profiles.md).

An adapter must select the trusted origin, preserve raw path/query bytes and emit
the returned status, headers and body. Core does not install routes, perform
network requests or establish TLS, signature, ownership or client trust.


## Development using a local source checkout

For development, create an empty consumer directory and configure a local path
repository. Replace the illustrative absolute path with your Core checkout.
The `@dev` constraint installs the local development source; use the standard
Composer command above for normal package installation.

```sh
composer init --name=example/core-consumer --no-interaction
composer config repositories.core path /absolute/path/to/well-known
composer require alianet/well-known:@dev --no-interaction
```
