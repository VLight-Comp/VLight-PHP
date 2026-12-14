<?php

namespace VLight\AI\Exceptions;

use RuntimeException;

/**
 * Base exception for the AI component.
 *
 * Thrown for configuration problems (missing API key, unknown provider)
 * and transport failures (DNS, TLS, timeouts) where no HTTP response exists.
 */
class AIException extends RuntimeException
{
}
