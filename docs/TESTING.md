# Testing

## Running

```sh
composer install
php vendor/bin/phpunit
```

## Test files

All tests are in `tests/`, in the namespace `Trysac\WpHeadlessApiKit\Tests`.

- `tests/CursorCacheTest.php`: cursor round trips for a fixed set of offsets (a data provider seeded with `mt_srand(42)`), rejection of a cursor signed with another secret, rejection of malformed cursors, negative offsets encoded as 0, `CacheStore` eviction of the oldest entries, expiry with an injected clock, the default clock, rejection of bad `CacheStore` arguments, `Permission` behaviour and `Response::header()` lookup.
- `tests/EndpointTest.php`: out-of-range parameter refused with 400, conversion of values before the handler, output limited to declared fields, ETag and 304 handling, the cache expiring with the clock (test `the cache expires with the clock`), cache key independent of parameter order, user responses never cached, 403 for a refused user, cursor pagination over five items, conditional requests on cached pages, a changed cursor refused, missing permission and shape errors, a throwing handler giving a generic 500, bad handler results giving 500, rejection of bad configuration and the accessors.
- `tests/KitTest.php`: `Kit::register()` calls `register_rest_route` once per endpoint with the namespace, methods, args and permission callback, using Brain Monkey doubles; `add()` refusing an endpoint without permission; namespace validation; and the WordPress callback adapting a request object, including a conditional request.
- `tests/ParamShapeTest.php`: rejected integer inputs, integer conversion and defaults, required parameters, boolean and string conversion and rejection, declaration errors, `Shape` keeping only declared fields with casts, and `Shape` errors.

## Notes

- The tests use no network and no wall clock; the cache tests inject a clock.
- The WordPress callback branch that returns `WP_REST_Response` is not covered: the tests never define that class.
- The library has not been run inside a WordPress site.
