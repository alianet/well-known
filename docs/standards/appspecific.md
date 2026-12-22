# Application-specific files

Path `/.well-known/appspecific/{name}` serves a file for one explicitly configured reverse DNS name.

[Usage 1–5, revised 2021-05-25](https://github.com/Vroo/well-known-uri-appspecific/blob/main/well-known-uri-for-application-specific-purposes.txt)
requires lowercase ASCII labels based on a domain controlled by the application.
Use Punycode for IDNs. Additional labels are allowed and a common extension is
recommended. Verify ownership and IDNA conversion separately. Core checks name
syntax (2 or more labels of 1–63 bytes, 253 bytes total), without DNS lookups.

```php
use Alianet\WellKnown\Http\AppSpecific;
use Alianet\WellKnown\Http\AppSpecificFile;
use Alianet\WellKnown\Http\ServiceResolver;

$resolver = new ServiceResolver(['https://client.example' => [
    AppSpecific::publish('com.example.info.json', new AppSpecificFile($publicBytes, 'application/json')),
    AppSpecific::publish('com.example.status.txt', $store),
]]);
```

Supply trusted bytes or implement `Alianet\WellKnown\Http\AppSpecificStore`.
Look up the exact origin and name. Return null for 404. Map unmatched resolver
results to 404. No directory listing, wildcard, parent or www inheritance,
filesystem reads or static generation. Publication is disabled by default.

The application defines the payload. This profile accepts up to 1 MiB,
application/octet-stream (default), application/json or text/plain. It blocks
PEM private key markers and ASCII controls except tab, CR and LF. Check format
and remove secrets yourself. Provider failures give an empty 500. GET and
HEAD accept no request body (413), other methods get 405. Responses use
no-store. Strict publication requires HTTPS. Local development and testing
allow HTTP. The specification recommends HTTPS.

For delegation use `AppSpecific::redirect($name, $origin, $httpsTargetOrigin)`.
The 302 preserves the path and drops the query. Use a separate trusted
origin and prevent loops. Verify client support and domain relationships
under Usage 3.1–3.4 before relying on redirects.
