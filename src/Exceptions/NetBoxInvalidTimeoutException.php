<?php

namespace Cis\NetBox\Exceptions;

use Exception;
use Throwable;

class NetBoxInvalidTimeoutException extends Exception
{
    public function __construct(
        string $message = "",
        int $code = 0,
        Throwable|null $previous = null
    )
    {
        parent::__construct($message, $code, $previous);
        if ($this->message === '') {
            $this->message = 'The timeout must be 0 (no timeout) or a positive number of seconds.';
        }

    }
}
