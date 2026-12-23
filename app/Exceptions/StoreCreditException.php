<?php

namespace App\Exceptions;

use RuntimeException;

/** Thrown when a store credit change is not allowed. Rendered as HTTP 422. */
class StoreCreditException extends RuntimeException
{
    public static function because(string $message): self
    {
        return new self($message);
    }
}
