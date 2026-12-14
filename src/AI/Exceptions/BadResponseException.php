<?php

namespace VLight\AI\Exceptions;

use Throwable;

/**
 * The provider answered with an HTTP error (4xx/5xx) or an error event mid-stream.
 *
 * Use the accessors to branch on the failure instead of matching the message:
 * - getStatus():    HTTP status (0 when the error arrived inside a stream)
 * - getErrorType(): provider error type, e.g. "rate_limit_error", "overloaded_error"
 * - getRequestId(): provider request id, useful when contacting support
 */
class BadResponseException extends AIException
{
    /** Seconds from the provider's retry-after header, when it sent one. */
    public ?float $retryAfter = null;

    public function __construct(
        string $message,
        private int $status = 0,
        private ?string $errorType = null,
        private ?string $requestId = null,
        private ?string $body = null,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, $status, $previous);
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    public function getErrorType(): ?string
    {
        return $this->errorType;
    }

    public function getRequestId(): ?string
    {
        return $this->requestId;
    }

    /** Raw response body, for debugging. Do not show it to end users. */
    public function getBody(): ?string
    {
        return $this->body;
    }

    public function isRateLimited(): bool
    {
        return $this->status === 429 || $this->errorType === 'rate_limit_error';
    }

    public function isOverloaded(): bool
    {
        return $this->status === 529 || $this->errorType === 'overloaded_error';
    }

    public function isAuthError(): bool
    {
        return $this->status === 401 || $this->status === 403;
    }
}
