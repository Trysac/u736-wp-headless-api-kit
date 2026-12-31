<?php

declare(strict_types=1);

namespace Trysac\WpHeadlessApiKit;

/**
 * A typed GET endpoint: declared parameters, a fixed output shape, cursor pages and a cache with ETag.
 *
 * The handler receives the converted parameters, the page offset and the fetch limit (page size plus one
 * for paginated endpoints, 0 otherwise). A paginated handler returns a list of items, others one item.
 *
 * Note: there is no single-flight lock; PHP requests do not share memory, so concurrent misses each run the handler.
 */
final class Endpoint
{
    private const JSON = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

    /** @var list<Param> */
    private array $params = [];

    private ?Shape $shape = null;

    private ?Permission $permission = null;

    private ?CacheStore $cache = null;

    private int $ttl = 0;

    private int $pageSize = 0;

    private string $secret = '';

    /**
     * @param \Closure(array<string, mixed>, int, int): mixed $handler
     */
    private function __construct(private readonly string $route, private readonly \Closure $handler) {}

    /**
     * Starts a GET endpoint for a route such as /posts.
     *
     * @param callable(array<string, mixed>, int, int): mixed $handler
     */
    public static function get(string $route, callable $handler): self
    {
        if (1 !== preg_match('#^/[\x21-\x7e]{0,199}\z#', $route)) {
            throw new \InvalidArgumentException('invalid route');
        }

        return new self($route, \Closure::fromCallable($handler));
    }

    /**
     * Returns a copy that also declares the parameter.
     */
    public function withParam(Param $param): self
    {
        $copy = clone $this;
        $copy->params[] = $param;

        return $copy;
    }

    /**
     * Returns a copy with the output shape.
     */
    public function withShape(Shape $shape): self
    {
        $copy = clone $this;
        $copy->shape = $shape;

        return $copy;
    }

    /**
     * Returns a copy with the permission.
     */
    public function withPermission(Permission $permission): self
    {
        $copy = clone $this;
        $copy->permission = $permission;

        return $copy;
    }

    /**
     * Returns a copy that caches public responses in the store for the given seconds.
     */
    public function withCache(CacheStore $store, int $ttl): self
    {
        if ($ttl < 1) {
            throw new \InvalidArgumentException('ttl must be at least 1');
        }
        $copy = clone $this;
        $copy->cache = $store;
        $copy->ttl = $ttl;

        return $copy;
    }

    /**
     * Returns a copy that serves pages of the given size (1 to 100) with cursors signed by the secret.
     */
    public function paginated(int $pageSize, string $secret): self
    {
        if ($pageSize < 1 || $pageSize > 100) {
            throw new \InvalidArgumentException('pageSize must be between 1 and 100');
        }
        if (strlen($secret) < 16) {
            throw new \InvalidArgumentException('the cursor secret needs at least 16 characters');
        }
        $copy = clone $this;
        $copy->pageSize = $pageSize;
        $copy->secret = $secret;

        return $copy;
    }

    /**
     * Returns the route.
     */
    public function route(): string
    {
        return $this->route;
    }

    /**
     * Returns the declared parameters.
     *
     * @return list<Param>
     */
    public function params(): array
    {
        return $this->params;
    }

    /**
     * Tells whether the endpoint serves cursor pages.
     */
    public function isPaginated(): bool
    {
        return $this->pageSize > 0;
    }

    /**
     * Returns the declared permission.
     *
     * @throws \LogicException when no permission was declared
     */
    public function permission(): Permission
    {
        return $this->permission ?? throw new \LogicException('permission is required for ' . $this->route);
    }

    /**
     * Checks that the permission and the shape are declared.
     *
     * @throws \LogicException when one of them is missing
     */
    public function assertComplete(): void
    {
        $this->permission();
        $this->shape();
    }

    /**
     * Handles a request and returns the response.
     *
     * @param array<array-key, mixed> $query the raw request parameters
     * @param array<string, string> $headers the request headers
     *
     * @throws \LogicException when the permission or the shape was not declared
     */
    public function handle(array $query, array $headers = []): Response
    {
        $permission = $this->permission();
        $shape = $this->shape();
        if (!$permission->allows()) {
            return self::failure(403, ['error' => 'forbidden']);
        }
        $private = !$permission->isOpen();
        try {
            $params = [];
            foreach ($this->params as $param) {
                $params[$param->name()] = $param->resolve($query);
            }
            ksort($params);
            $offset = $this->offset($query);
        } catch (KitException $e) {
            $body = ['error' => $e->errorCode()];
            if ($e instanceof InvalidParameterException) {
                $body['parameter'] = $e->parameter();
            }

            return self::failure(400, $body);
        }
        $cache = $private || $this->ttl < 1 ? null : $this->cache;
        $key = '';
        if (null !== $cache) {
            $key = hash('sha256', json_encode([$this->route, $params, $offset], self::JSON));
            $hit = $cache->get($key);
            if (null !== $hit) {
                return self::conditional($hit, $headers);
            }
        }
        try {
            $response = $this->execute($shape, $params, $offset, $private);
        } catch (\Throwable) {
            return self::failure(500, ['error' => 'internal_error']);
        }
        $cache?->set($key, $response, $this->ttl);

        return self::conditional($response, $headers);
    }

    private function shape(): Shape
    {
        return $this->shape ?? throw new \LogicException('shape is required for ' . $this->route);
    }

    /**
     * @param array<array-key, mixed> $query
     */
    private function offset(array $query): int
    {
        if ($this->pageSize < 1 || !array_key_exists('cursor', $query) || null === $query['cursor']) {
            return 0;
        }
        if (!is_string($query['cursor'])) {
            throw new InvalidCursorException();
        }

        return Cursor::decode($query['cursor'], $this->secret);
    }

    /**
     * @param array<string, mixed> $params
     */
    private function execute(Shape $shape, array $params, int $offset, bool $private): Response
    {
        $limit = $this->pageSize > 0 ? $this->pageSize + 1 : 0;
        $result = ($this->handler)($params, $offset, $limit);
        if (!is_array($result)) {
            throw new \UnexpectedValueException('the handler must return an array');
        }
        if ($this->pageSize > 0) {
            $items = array_values($result);
            $next = null;
            if (count($items) > $this->pageSize) {
                $items = array_slice($items, 0, $this->pageSize);
                $next = Cursor::encode($offset + $this->pageSize, $this->secret);
            }
            $data = [];
            foreach ($items as $item) {
                if (!is_array($item)) {
                    throw new \UnexpectedValueException('an item must be an array');
                }
                $data[] = $shape->apply($item);
            }
            $payload = ['items' => $data, 'next_cursor' => $next];
        } else {
            $payload = $shape->apply($result);
        }
        $body = json_encode($payload, self::JSON);
        $headers = ['Content-Type' => 'application/json; charset=utf-8'];
        if ($private) {
            $headers['Cache-Control'] = 'private, no-store';
        } else {
            $headers['ETag'] = '"' . substr(hash('sha256', $body), 0, 32) . '"';
            $headers['Cache-Control'] = null !== $this->cache && $this->ttl > 0 ? 'public, max-age=' . $this->ttl : 'no-cache';
        }

        return new Response(200, $body, $headers);
    }

    /**
     * @param array<string, string> $headers
     */
    private static function conditional(Response $response, array $headers): Response
    {
        $etag = $response->header('ETag');
        if (null === $etag) {
            return $response;
        }
        $sent = null;
        foreach ($headers as $name => $value) {
            if (0 === strcasecmp($name, 'If-None-Match')) {
                $sent = $value;
            }
        }
        if (null === $sent) {
            return $response;
        }
        foreach (explode(',', $sent) as $candidate) {
            $candidate = trim($candidate);
            if (str_starts_with($candidate, 'W/')) {
                $candidate = substr($candidate, 2);
            }
            if ('*' === $candidate || $candidate === $etag) {
                return new Response(304, '', ['ETag' => $etag, 'Cache-Control' => $response->header('Cache-Control') ?? 'no-cache']);
            }
        }

        return $response;
    }

    /**
     * @param array<string, string> $body
     */
    private static function failure(int $status, array $body): Response
    {
        return new Response($status, json_encode($body, self::JSON), [
            'Content-Type' => 'application/json; charset=utf-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
