<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A URL was refused by the public-address guard. `reason` is a short
 * machine-readable code so callers can map it to their own message:
 * host, scheme, credentials, port, resolve or private.
 */
class UnsafeUrlException extends RuntimeException
{
    public function __construct(string $message, public readonly string $reason)
    {
        parent::__construct($message);
    }
}
