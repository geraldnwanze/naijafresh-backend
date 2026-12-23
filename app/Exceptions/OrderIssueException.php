<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when a problem report is not allowed (too late, not delivered, item
 * already reported, refunding more than the items cost). Rendered as HTTP 422.
 */
class OrderIssueException extends RuntimeException
{
    public static function because(string $message): self
    {
        return new self($message);
    }
}
