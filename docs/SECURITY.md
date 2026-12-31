# Security notes

## Threat model

`trysac/u736-wp-headless-api-kit` is a library without network or file I/O. It runs inside the host application's request and produces a `Response` value.

### Defended

- **Parameter abuse**: every declared parameter is converted and range-checked before the handler runs. Integers given as strings must match `-?[0-9]{1,18}`. Strings are checked for type, maximum length and the allowed list, compared strictly. Unknown parameters are ignored.
- **Internal field leakage**: only the fields declared in the `Shape` reach the body. Non-scalar values of declared fields raise an error, which becomes a 500.
- **Error detail leakage**: a throwing handler produces 500 `internal_error`; the exception message is not returned.
- **Cursor tampering**: a cursor is `base64url(offset.signature)`, where the signature is an HMAC-SHA256 of the offset, truncated to 16 hex characters. Verification uses `hash_equals`. A changed, malformed, too long or wrongly signed cursor gives 400 `invalid_cursor`. Cursor length is capped at 200 characters and the offset at 9 digits.
- **Private data caching**: endpoints with `Permission::user()` are never cached and get `Cache-Control: private, no-store`, including 403 responses.
- **Unbounded memory in the cache**: `CacheStore` evicts the oldest entries above `maxEntries` (default 256).
- **Weak secrets for cursors**: `paginated()` refuses a secret shorter than 16 characters.
- **Unsafe routes**: a route must start with `/` and contain only printable ASCII, up to 200 characters.

### Not defended

- **Authentication and authorisation logic**: the library does not authenticate anyone. `Permission::user()` runs the caller's callback, and the correctness of that callback is the caller's responsibility.
- **Data visibility in user responses**: `private, no-store` stops caches from storing the response, but the declared fields are still returned to the caller. Declared fields must not include data the caller may not see.
- **Cursor contents**: the offset is encoded, not encrypted, so anyone can read it. Only the signature guarantees integrity. A cursor stays valid as long as the secret does not change; rotating the secret invalidates all outstanding cursors.
- **Short signatures**: the cursor signature is 64 bits. This protects against guessing in practice but is not a strong MAC.
- **Denial of service**: there is no rate limiting, no request size limit and no single-flight lock. Concurrent cache misses each run the handler. Handler cost is not bounded.
- **Cache scope**: the cache is per PHP process and is not shared between workers, so it cannot be used to coordinate invalidation.
- **Cache poisoning through headers**: only `If-None-Match` is read from the request. No other header influences the response.
- **Supply chain**: the library has no runtime dependencies; `brain/monkey` is a development dependency only. Its integrity depends on Composer and the repository.

The WordPress callback passes through the request's parameters and the `if_none_match` header of the host application without further checks beyond the rules above.
