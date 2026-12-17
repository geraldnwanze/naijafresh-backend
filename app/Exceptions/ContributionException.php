<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when a savings plan action is not allowed (an option the pack does
 * not offer, paying out of order, ordering before the plan is paid up).
 * Rendered as HTTP 422 like CartException.
 */
class ContributionException extends RuntimeException
{
    public static function because(string $message): self
    {
        return new self($message);
    }
}
