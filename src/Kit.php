<?php

declare(strict_types=1);

namespace Trysac\WpHeadlessApiKit;

/**
 * Registers endpoints with the WordPress REST API under one namespace.
 */
final class Kit
{
    private const MAX_ENDPOINTS = 200;

    /** @var list<Endpoint> */
    private array $endpoints = [];

    /**
     * Creates a kit for a REST namespace such as site/v1.
     */
    public function __construct(private readonly string $namespace)
    {
        if (1 !== preg_match('#^[A-Za-z0-9_-]+/v[0-9]+\z#', $namespace)) {
            throw new \InvalidArgumentException('the namespace must look like site/v1');
        }
    }

    /**
     * Adds an endpoint.
     *
     * @throws \LogicException when the endpoint has no permission or no shape
     */
    public function add(Endpoint $endpoint): self
    {
        $endpoint->assertComplete();
        if (count($this->endpoints) >= self::MAX_ENDPOINTS) {
            throw new \LogicException('too many endpoints');
        }
        $this->endpoints[] = $endpoint;

        return $this;
    }

    /**
     * Calls register_rest_route once for each endpoint.
     *
     * @throws \LogicException when WordPress is not loaded
     */
    public function register(): void
    {
        $register = self::registerName();
        if (!is_callable($register)) {
            throw new \LogicException('register_rest_route is not available');
        }
        foreach ($this->endpoints as $endpoint) {
            $args = [];
            foreach ($endpoint->params() as $param) {
                $args[$param->name()] = self::arg($param->wpType());
            }
            if ($endpoint->isPaginated()) {
                $args['cursor'] = self::arg('string');
            }
            $permission = $endpoint->permission();
            $register($this->namespace, $endpoint->route(), [
                'methods' => 'GET',
                'callback' => $this->callbackFor($endpoint),
                'args' => $args,
                'permission_callback' => static fn(): bool => $permission->allows(),
            ]);
        }
    }

    /**
     * Builds the WordPress callback of an endpoint. The request object needs get_params() and get_header().
     * It returns a WP_REST_Response when WordPress is loaded and a Response otherwise.
     *
     * @return \Closure(object): mixed
     */
    public function callbackFor(Endpoint $endpoint): \Closure
    {
        return static function (object $request) use ($endpoint): mixed {
            $getParams = [$request, 'get_params'];
            $getHeader = [$request, 'get_header'];
            $params = is_callable($getParams) ? $getParams() : [];
            $match = is_callable($getHeader) ? $getHeader('if_none_match') : null;
            $headers = is_string($match) ? ['If-None-Match' => $match] : [];
            $response = $endpoint->handle(is_array($params) ? $params : [], $headers);
            $class = 'WP_REST_Response';
            if (class_exists($class)) {
                $data = '' === $response->body ? null : json_decode($response->body, true);

                return new $class($data, $response->status, $response->headers);
            }

            return $response;
        };
    }

    /**
     * Names the WordPress function that registers a route.
     */
    private static function registerName(): string
    {
        return 'register_rest_route';
    }

    /**
     * @return array<string, mixed>
     */
    private static function arg(string $type): array
    {
        return [
            'required' => false,
            'type' => $type,
            'validate_callback' => static fn(): bool => true,
            'sanitize_callback' => static fn(mixed $value): mixed => $value,
        ];
    }
}
