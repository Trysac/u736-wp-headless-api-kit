<?php

declare(strict_types=1);

namespace Trysac\WpHeadlessApiKit;

/**
 * Base class of every error raised by this library.
 */
abstract class KitException extends \RuntimeException
{
    /**
     * Creates the error.
     */
    public function __construct(private readonly string $errorCode, string $message = '', ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    /**
     * Returns the stable machine-readable error code.
     */
    public function errorCode(): string
    {
        return $this->errorCode;
    }
}
