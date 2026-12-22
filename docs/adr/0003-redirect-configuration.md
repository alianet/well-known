# ADR 0003 — Redirect configuration

Accepted on 2026-12-21.

## Context

Adapters need a shared input format and assessment for discovery redirects.
Document consumers expect every value in `Configuration::$documents` to be
renderable. A redirect has no document bytes. WebFinger needs a provider to
answer queries about a resource.

## Decision

Keep the flat `endpoints` map and split enabled entries into sorted
`documents` and `routes` maps. Only routes recognized by `Route::isRedirect()`
accept redirect settings. Require an explicit mode and location on opt-in.
Validate any supplied settings even on disabled routes. Reject WebFinger
with `application_service_required` even when disabled.

Each immutable `RedirectRoute` exposes the validated location, route and
response policy. Assessment takes the caller's origin and profile each time.
Reuse the existing URI guard, assessor and HTTP policies. Keep the static
schema and document field layouts stable. Add a mixed schema and additive
route metadata to the version 1 catalog.

## Consequences

The static planner continues to consume documents only. Adapters must
explicitly handle routes, check assessment and apply the HTTP policy.
Parsing settings registers no handlers and makes no network requests.
See the [authoring guide](../authoring-schema.md#redirects).
