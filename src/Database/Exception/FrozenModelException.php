<?php

namespace VLight\Database\Exception;

use function sprintf;

/**
 * Exception thrown when a write method is called on a model frozen with the Freeze trait.
 *
 * @see \VLight\Database\Traits\Freeze
 */
class FrozenModelException extends \LogicException
{
    public static function fromMethod(string $method, string $model): self
    {
        return new self(
            sprintf('Cannot call "%s" on frozen model %s. Call unfreeze() first.', $method, $model)
        );
    }
}
