# Declare endpoints once as immutable builders with a fixed output shape

Status: accepted (generated, pending human review)

## Context

Headless WordPress sites repeat hand-written REST endpoints with unchecked parameters, leaking internal fields and no cache headers. WordPress cannot be loaded in unit tests.

## Decision

An immutable Endpoint builder declares parameters, a mandatory Shape, a mandatory Permission, an optional CacheStore and signed cursor pagination. Endpoint::handle is pure PHP and framework neutral. Kit only adapts to WordPress by calling register_rest_route dynamically, with validation disabled on the WordPress side so error bodies stay ours. Shapes whitelist output fields, cursors are HMAC signed, handler failures give a generic 500, and user endpoints are never cached.

## Consequences

Endpoints are testable without WordPress and the output cannot leak undeclared fields. The WordPress adapter is only checked with test doubles, not inside a real site. Caching is in-memory per process; a persistent store would need another CacheStore implementation.
