# wp-headless-api-kit

Typed REST endpoints for headless WordPress: declared parameters, stable JSON output, cursor pages and a cache with ETag.

## Install

The package is not published yet. Install it from the repository:

```
composer config repositories.kit vcs https://github.com/Trysac/u736-wp-headless-api-kit
composer require trysac/u736-wp-headless-api-kit:dev-main
```

The library requires PHP 8.4 or later and uses only the standard library at runtime.

## Problem

Each headless site writes its own endpoints, with unchecked parameters, internal fields that leak and no cache. This library declares an endpoint once and gives validation, a fixed output shape and correct cache headers.

## Usage

```php
<?php
require 'vendor/autoload.php';
use Trysac\WpHeadlessApiKit\{Endpoint, Param, Permission, Shape};
$e = Endpoint::get('/posts', fn (array $p): array => ['id' => 1, 'slug' => 'a', 'title' => 'A', 'updated_at' => 'now', 'post_password' => 'x'])
    ->withParam(Param::int('per_page', 1, 50))
    ->withShape(Shape::of(['id' => 'int', 'slug' => 'string', 'title' => 'string', 'updated_at' => 'string']))
    ->withPermission(Permission::open());
echo $e->handle(['per_page' => '10'])->body, "\n", $e->handle(['per_page' => '100'])->body, "\n";
```

The first call returns only the declared fields (id, slug, title, updated_at); post_password is dropped. The second call returns status 400 with the body {"error":"invalid_parameter","parameter":"per_page"}.

In WordPress, `(new Kit('site/v1'))->add($endpoint)->register();` calls `register_rest_route` once for each endpoint. Every endpoint must declare a permission and a shape, otherwise `add()` throws a `LogicException`.

## Public API

- `Endpoint::get(string $route, callable $handler)`: the handler receives the converted parameters, the page offset and the fetch limit, and returns one item, or a list of items for paginated endpoints.
- `Endpoint` builders (each returns a copy): `withParam(Param)`, `withShape(Shape)`, `withPermission(Permission)`, `withCache(CacheStore, int $ttl)`, `paginated(int $pageSize, string $secret)`.
- `Endpoint::handle(array $query, array $headers = []): Response`; also `route()`, `params()`, `isPaginated()`, `permission()`, `assertComplete()`.
- `Param::int(name, min, max, default, required)`, `Param::bool(name, default, required)`, `Param::string(name, maxLength = 200, allowed = [], default, required)`.
- `Shape::of(array $fields)` with the types `int`, `string`, `bool` and `float`; `apply(array $item)` keeps only the declared fields.
- `Permission::open()` for public endpoints, `Permission::user(callable $check)` for endpoints that need a user; `isOpen()` and `allows()`.
- `Cursor::encode(int $offset, string $secret)` and `Cursor::decode(string $cursor, string $secret)`.
- `CacheStore(int $maxEntries = 256, ?Closure $clock = null)` with `get()`, `set(key, Response, ttl)` and `count()`.
- `Kit(string $namespace)`, for example `site/v1`, with `add(Endpoint)`, `register()` and `callbackFor(Endpoint)`.
- `Response`: `status`, `body`, `headers` and `header(string $name)`, a case-insensitive lookup.

### Errors

- 400 `invalid_parameter`, with the name of the parameter in `parameter`.
- 400 `invalid_cursor` for a malformed, too long or altered cursor.
- 403 `forbidden` when the permission check refuses the call.
- 500 `internal_error` when the handler throws or returns a value of the wrong type. The exception message is never returned.
- `InvalidParameterException` and `InvalidCursorException` extend `KitException` and expose `errorCode()`.
- `LogicException` when an endpoint lacks a permission or a shape, when a kit holds more than 200 endpoints, or when WordPress is not loaded at `register()`.
- `InvalidArgumentException` for invalid declarations, such as a bad namespace, route, parameter name, cache TTL or page size.

### Limits and options

- Route: at most 200 printable ASCII characters, starting with `/`.
- Integer parameters given as strings accept up to 18 digits without leading zeros; string parameters default to a maximum length of 200.
- Page size: 1 to 100. The cursor secret needs at least 16 characters. Cursors are at most 200 characters long.
- A kit holds at most 200 endpoints.
- The cache lives in memory within one PHP process. It is used only by public endpoints. When `maxEntries` is exceeded, the oldest entries are evicted. Expired entries are removed when they are read.
- There is no single-flight lock: concurrent cache misses each run the handler.
- Cache-Control is `public, max-age=<ttl>` for cached public endpoints, `no-cache` for other public endpoints, and `private, no-store` for user endpoints.

See [docs/SECURITY.md](docs/SECURITY.md) for the threat model and [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) for the design.

## Testing status

The WordPress functions are replaced with test doubles (Brain Monkey). The library has not been run inside a WordPress site. No test uses the network.

## How to verify

```
composer install
php vendor/bin/phpunit
```
