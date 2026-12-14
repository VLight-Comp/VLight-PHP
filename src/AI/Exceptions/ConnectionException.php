<?php

namespace VLight\AI\Exceptions;

use Throwable;

/**
 * The request never got a complete HTTP answer: DNS, TLS, timeout, or a stream cut off.
 *
 * isRetryable() is false once part of a streamed answer was already handed to the caller,
 * because sending the request again would repeat that output.
 */
class ConnectionException extends AIException
{
    public function __construct(string $message, private bool $retryable = true, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    public function isRetryable(): bool
    {
        return $this->retryable;
    }
}
