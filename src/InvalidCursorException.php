<?php

declare(strict_types=1);

namespace Trysac\WpHeadlessApiKit;

/**
 * Raised when a page cursor is malformed, too long or was changed.
 */
final class InvalidCursorException extends KitException
{
    /**
     * Creates the error.
     */
    public function __construct()
    {
        parent::__construct('invalid_cursor', 'invalid cursor');
    }
}
