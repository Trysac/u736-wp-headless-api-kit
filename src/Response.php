<?php

declare(strict_types=1);

namespace Trysac\WpHeadlessApiKit;

/**
 * An immutable HTTP response produced by an endpoint.
 */
final class Response
{
    /** The HTTP status code. */
    public readonly int $status;

    /** The response body, empty for 304. */
    public readonly string $body;

    /**
     * The response headers.
     *
     * @var array<string, string>
     */
    public readonly array $headers;

    /**
     * Creates a response.
     *
     * @param array<string, string> $headers the response headers
     */
    public function __construct(int $status, string $body, array $headers = [])
    {
        $this->status = $status;
        $this->body = $body;
        $this->headers = $headers;
    }

    /**
     * Returns a header value by case-insensitive name, or null when absent.
     */
    public function header(string $name): ?string
    {
        foreach ($this->headers as $key => $value) {
            if (0 === strcasecmp($key, $name)) {
                return $value;
            }
        }

        return null;
    }
}
