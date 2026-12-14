<?php
namespace VLight\Database\Traits;

use VLight\Database\Exception\FrozenModelException;

use function in_array;
use function strtolower;

/**
 * **Freeze Trait**
 *
 * Makes a model instance read-only in memory. While frozen, write methods
 * (insert, update, delete, create, ...) throw FrozenModelException; reads still work.
 *
 * The state is not stored in the database: it lasts only as long as this instance.
 *
 * Example:
 *   $post = (new Post())->freeze();
 *   $post->select()->fetchAll();              // OK
 *   $post->where('id', 1)->update([...]);     // throws FrozenModelException
 */
trait Freeze
{
    /**
     * @var bool
     */
    protected bool $frozen = false;

    /**
     * Freeze the model: write methods throw until unfreeze() is called.
     *
     * @return static
     */
    public function freeze(): static
    {
        $this->frozen = true;
        return $this;
    }

    /**
     * Allow writes again.
     *
     * @return static
     */
    public function unfreeze(): static
    {
        $this->frozen = false;
        return $this;
    }

    /**
     * Check if the model is frozen.
     */
    public function isFrozen(): bool
    {
        return $this->frozen;
    }

    /**
     * Throw if the model is frozen and the method writes data.
     *
     * @throws FrozenModelException
     */
    public function guardFrozen(string $method): void
    {
        if ($this->frozen && in_array(strtolower($method), $this->frozenWriteMethods(), true)) {
            throw FrozenModelException::fromMethod($method, static::class);
        }
    }

    /**
     * Lower-case names of the Builder and Mapper methods that write data.
     *
     * @return string[]
     */
    protected function frozenWriteMethods(): array
    {
        return [
            // Builder
            'insert', 'update', 'delete', 'softdelete',
            // Mapper
            'create', 'insertgetid', 'executeupdate', 'executedelete', 'restore',
        ];
    }
}
