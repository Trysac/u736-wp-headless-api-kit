<?php

declare(strict_types=1);

namespace Trysac\WpHeadlessApiKit;

/**
 * Who may call an endpoint. Every endpoint must declare one.
 */
final class Permission
{
    /**
     * @param (\Closure(): mixed)|null $check
     */
    private function __construct(private readonly ?\Closure $check) {}

    /**
     * A public endpoint: anybody may call it and responses may be cached.
     */
    public static function open(): self
    {
        return new self(null);
    }

    /**
     * An endpoint that needs a user; the callback returns whether the current user may call it.
     *
     * @param callable(): mixed $check
     */
    public static function user(callable $check): self
    {
        return new self(\Closure::fromCallable($check));
    }

    /**
     * Tells whether the endpoint is public.
     */
    public function isOpen(): bool
    {
        return null === $this->check;
    }

    /**
     * Runs the check and tells whether the call is allowed.
     */
    public function allows(): bool
    {
        return null === $this->check || true === (bool) ($this->check)();
    }
}
