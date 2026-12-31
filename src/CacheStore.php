<?php

declare(strict_types=1);

namespace Trysac\WpHeadlessApiKit;

/**
 * An in-memory response cache with a TTL, an injectable clock and a maximum number of entries.
 */
final class CacheStore
{
    /** @var array<string, array{Response, int}> */
    private array $entries = [];

    /** @var \Closure(): int */
    private readonly \Closure $clock;

    /**
     * Creates the store; the clock returns the current time in seconds.
     *
     * @param (\Closure(): int)|null $clock
     */
    public function __construct(private readonly int $maxEntries = 256, ?\Closure $clock = null)
    {
        if ($maxEntries < 1) {
            throw new \InvalidArgumentException('maxEntries must be at least 1');
        }
        $this->clock = $clock ?? static fn(): int => time();
    }

    /**
     * Returns a live entry, or null when it is missing or expired.
     */
    public function get(string $key): ?Response
    {
        if (!isset($this->entries[$key])) {
            return null;
        }
        [$response, $expires] = $this->entries[$key];
        if ($this->now() > $expires) {
            unset($this->entries[$key]);

            return null;
        }

        return $response;
    }

    /**
     * Stores a response for the given number of seconds, evicting the oldest entries over the limit.
     */
    public function set(string $key, Response $response, int $ttl): void
    {
        if ($ttl < 1) {
            throw new \InvalidArgumentException('ttl must be at least 1');
        }
        unset($this->entries[$key]);
        $this->entries[$key] = [$response, $this->now() + $ttl];
        while (count($this->entries) > $this->maxEntries) {
            $oldest = array_key_first($this->entries);
            unset($this->entries[$oldest]);
        }
    }

    /**
     * Returns the number of stored entries, expired ones included until they are read.
     */
    public function count(): int
    {
        return count($this->entries);
    }

    private function now(): int
    {
        return ($this->clock)();
    }
}
