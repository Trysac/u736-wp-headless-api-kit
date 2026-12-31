# Architecture

`wp-headless-api-kit` declares typed REST endpoints for headless WordPress once and gives parameter validation, a fixed JSON output shape, cursor pages and an ETag cache.

## Components

| Class | Role |
|---|---|
| `Kit` | Holds the endpoints of one REST namespace and calls `register_rest_route` once per endpoint. |
| `Endpoint` | Immutable builder and request handler: parameters, shape, permission, cache, pagination. |
| `Param` | A declared parameter (`integer`, `boolean`, `string`) that converts and validates raw values. |
| `Shape` | Declared output fields; undeclared fields never reach the body. |
| `Cursor` | Opaque page cursor: base64url of `offset.signature`, where the signature is the first 16 hex characters of an HMAC-SHA256. |
| `Permission` | `Permission::open()` or `Permission::user(callable)`; every endpoint must declare one. |
| `CacheStore` | In-memory TTL cache with an injectable clock and a maximum number of entries; the oldest entry is evicted first. |
| `Response` | Immutable status, body and headers. |
| `KitException`, `InvalidParameterException`, `InvalidCursorException` | Errors with a stable `errorCode()`. |

## Request flow

1. The permission is checked; a refused call gets 403 `forbidden`.
2. Parameters are converted in declaration order and the result is sorted by name. An invalid parameter gives 400 `invalid_parameter`. A bad cursor gives 400 `invalid_cursor`.
3. For public endpoints with a cache, the key is a SHA-256 hash of the route, the sorted converted parameters and the offset. The order of the request parameters therefore does not matter.
4. The handler runs with the parameters, the offset and the fetch limit (page size plus one for paginated endpoints). Any `Throwable` gives 500 `internal_error`.
5. For paginated endpoints, one extra item signals a next page; the next cursor encodes offset plus page size. Items and the single item go through the `Shape` and are encoded as JSON.
6. Public responses get an ETag (first 32 hex characters of the SHA-256 of the body). A matching `If-None-Match` gives 304 with an empty body. Weak validators and `*` are accepted.
7. Responses of user endpoints are never cached and carry `Cache-Control: private, no-store`.

## Decisions

- WordPress is reached only through `register_rest_route`, which is called dynamically, so the library has no hard dependency on WordPress.
- The `args` passed to WordPress carry no validation of their own (`validate_callback` always returns true), so the error bodies come only from this library.
- `callbackFor()` builds the WordPress callback. It reads `get_params()` and `get_header('if_none_match')` from the request object. It returns a `WP_REST_Response` when that class exists and a `Response` otherwise. The `WP_REST_Response` branch is not covered by the tests.
- Limits: cursors up to 200 characters, string parameters up to their declared length (200 by default), at most 200 endpoints per kit, and cache entries capped by `CacheStore`.

The WordPress functions are replaced by test doubles in the tests. The library has not been run inside a WordPress site.
