# Project record

## Objective

Typed REST endpoints for headless WordPress: declared parameters, stable JSON output, cursor pages and a cache with ETag. Each headless site otherwise writes its own endpoints, with unchecked parameters, internal fields that leak and no cache.

## Scope

- In scope: the public API described in [README.md](../README.md): `Kit`, `Endpoint`, `Param`, `Shape`, `Cursor`, `Permission`, `CacheStore`, with `Response` and the typed exceptions.
- In scope: parameter validation and conversion, a fixed output shape, opaque signed cursors, ETag with 304, a TTL cache with an injectable clock and a maximum number of entries, private responses for user endpoints, and a generic 500 error.
- Out of scope: GraphQL, authentication, writing content and a client library.

## Timeline

| Date | Event                                                 |
| ---- | ----------------------------------------------------- |
| 2026 | Repository created from the factory utility template. |

## Effort metrics

Values are filled by the factory; a value that has not been measured reads "pending measurement".

| Metric                  | Value               |
| ----------------------- | ------------------- |
| Tokens (input / output) | 2986899 / 192952    |
| Hours (human)           | pending measurement |
| Cost (USD)              | 0.8007              |
