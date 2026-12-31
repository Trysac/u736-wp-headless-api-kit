<?php

declare(strict_types=1);

namespace Trysac\WpHeadlessApiKit;

/**
 * Raised when a request parameter is missing or invalid.
 */
final class InvalidParameterException extends KitException
{
    /**
     * Creates the error for a parameter name.
     */
    public function __construct(private readonly string $parameter)
    {
        parent::__construct('invalid_parameter', 'invalid parameter: ' . substr($parameter, 0, 64));
    }

    /**
     * Returns the name of the offending parameter.
     */
    public function parameter(): string
    {
        return $this->parameter;
    }
}
