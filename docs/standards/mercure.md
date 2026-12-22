# Mercure hub

Disabled by default. Use `Http\Mercure::paths()[0]` for the fixed service
path `/.well-known/mercure`. Query parameters are separate from the path.
Look up `Capability\ResourceCatalog::forRegistration('mercure')[0]` and
call `publicationOriginIssue($origin, $profile)` to check transport.
HTTP produces a strict error or a development/testing warning.
Core provides no local document, route, redirect or HTTP handler.

[Mercure](https://mercure.rocks/spec) and
[draft-08](https://datatracker.ietf.org/doc/html/draft-dunglas-mercure-08)
§§3–7, 9.1 and 12.1 recommend this path. Discovery can advertise another URL.
The external hub accepts HTTPS GET subscriptions with repeated `match` or
`match_<type>` selectors and returns `text/event-stream`. A hub may support
safe body methods such as QUERY. HTTPS POST uses UTF-8
`application/x-www-form-urlencoded` with at least one `topic`. The first
topic is canonical and `data` is optional in the publication form.
Publishers need authorization for every topic. A successful POST returns
200 with the generated ID as UTF-8 `text/plain`. Dispatched updates carry
an event ID and the resource update in the SSE data field. Reconnecting
subscribers send `Last-Event-ID` to resume.

The hub owns matcher validation, OAuth, replay, CORS and connection limits.
Use the authorization header or supported secure cookie. Never put tokens
in URLs. Disable caching, buffering and query logging throughout the chain.
The optional subscriptions API under a child path requires separate routing.
