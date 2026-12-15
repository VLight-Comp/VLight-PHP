<?php

namespace App\Model;

use VLight\Database\Adapter\MysqliAdapter;
use VLight\Database\Adapter\Sqlite3Adapter;
use VLight\Database\Adapter\PdoMysqlAdapter;
use VLight\Database\Adapter\PdoSqliteAdapter;
use VLight\Database\DatabaseManager;
use VLight\Database\Exception\CallWrongMethodOnDbDesign;
use VLight\Database\Interfaces\BuilderInterface;

/**
 * #### Model database proxy
 * Database proxy to Mapper/Builder.
 *
 * The actual implementation behind this model depends on env('DB_DESIGN'):
 * - 'builder': forwards to Query Builder with fluent methods
 * - 'mapper': forwards to Mapper with CRUD helpers
 *
 * @method \VLight\Database\Interfaces\BuilderInterface table(string $table) Set the table for the query.
 * @method \VLight\Database\Interfaces\BuilderInterface select($columns = ['*']) Select columns for the query.
 * @method \VLight\Database\Interfaces\BuilderInterface where($column, $value = null, $operator = null) Add a where condition to the query.
 * @method \VLight\Database\Interfaces\BuilderInterface insert(array $data) Insert data into the table.
 * @method \VLight\Database\Interfaces\BuilderInterface update(array $data) Update data in the table.
 * @method \VLight\Database\Interfaces\BuilderInterface delete() Delete records from the table.
 * @method \VLight\Database\Interfaces\BuilderInterface softDelete(int|string|null $id = null) Soft delete records from the table.
 * @method \VLight\Database\Interfaces\BuilderInterface execute() Execute the query.
 * @method \VLight\Database\Interfaces\BuilderInterface fetchAll() Fetch all results from the query.
 * @method \VLight\Database\Interfaces\BuilderInterface fetch(string $type = 'assoc') Fetch a single result from the query.
 * @method \VLight\Database\Interfaces\BuilderInterface first(string $type = 'assoc') Fetch the first result from the query.
 * @method \VLight\Database\Interfaces\BuilderInterface get() Get the results from the query.
 *
 * @method \VLight\Database\Interfaces\MapperInterface find($id) Find a record by its ID.
 * @method \VLight\Database\Interfaces\MapperInterface findOrFail($id) Find a record by its ID or throw an exception if not found.
 * @method \VLight\Database\Interfaces\MapperInterface all() Get all records.
 * @method \VLight\Database\Interfaces\MapperInterface where($column, $value, $operator) Add a where condition to the query.
 * @method \VLight\Database\Interfaces\MapperInterface create(array $data) Create a new record.
 * @method \VLight\Database\Interfaces\MapperInterface update($id, array $data) Update a record by its ID.
 * @method \VLight\Database\Interfaces\MapperInterface delete($id) Delete a record by its ID.
 * @method \VLight\Database\Interfaces\MapperInterface insertGetId(array $data) Insert a new record and get its ID.
 * @method \VLight\Database\Interfaces\MapperInterface executeUpdate(array $data) Execute an update operation.
 * @method \VLight\Database\Interfaces\MapperInterface executeDelete() Execute a delete operation.
 * 
 */
class Model extends DatabaseManager
{
    /**
     * Summary of table
     * @var string
     */
    protected $table;
    /**
     * Optional columns to select (string|array|null)
     * @var mixed
     */
    protected $selectable;
    /**
     * Optional columns to fill (string|array|null)
     * @var mixed
     */
    protected $fillable;
    /**
     * Check if this model uses SoftDelete trait
     */
    protected function usesSoftDelete(): bool
    {
        $class = static::class;
        $softDeleteTrait = \VLight\Database\Traits\SoftDelete::class;
        
        // Check traits in this class and parent classes
        do {
            $traits = class_uses($class);
            if ($traits && in_array($softDeleteTrait, $traits)) {
                return true;
            }
        } while ($class = get_parent_class($class));
        
        return false;
    }

    /**
     * Initialize the DB instance.
     */
    public function __construct()
    {
        parent::__construct();
        if ($this->table) {
            $selectable = property_exists($this, 'selectable') ? $this->selectable : null;
            $this->mapper = $this->getMapper($this->table, $this->usesSoftDelete(), $selectable);
        }
    }

    /**
     * Handle dynamic method calls into the model.
     * @param string $method
     * @param array $args
     * @return mixed
     */
    public function __call($method, $args)
    {
        if (!is_object($this->mapper) || !method_exists($this->mapper, $method)) {
            $design = (string) env('DB_DESIGN');
            throw CallWrongMethodOnDbDesign::fromMethod((string) $method, $design);
        }

        // Freeze trait: refuse writes while frozen.
        $frozen = method_exists($this, 'isFrozen') && $this->isFrozen();
        if ($frozen) {
            $this->guardFrozen((string) $method);
        }

        $result = call_user_func_array([$this->mapper, $method], $args);

        // Keep builder chains (where()->update()) going through the model, so the guard sees them.
        if ($frozen && $result === $this->mapper) {
            return $this;
        }

        return $result;
    }

    /**
     * Handle dynamic static method calls into the model.
     * @param string $method
     * @param array $args
     * @return mixed
     */
    public static function __callStatic($method, $args)
    {
        $instance = new static();
        if (!is_object($instance->mapper) || !method_exists($instance->mapper, $method)) {
            $design = (string) env('DB_DESIGN');
            throw CallWrongMethodOnDbDesign::fromMethod((string) $method, $design);
        }

        return call_user_func_array([$instance->mapper, $method], $args);
    }

    /**
     * Refuse a write while the model is frozen (Freeze trait). Trait methods
     * call this, since they don't go through __call().
     */
    protected function guardWrite(string $method): void
    {
        if (method_exists($this, 'isFrozen') && $this->isFrozen()) {
            $this->guardFrozen($method);
        }
    }

    /**
     * Builder or mapper for this model; throws when the model has no table.
     * @return object
     */
    protected function store()
    {
        if (!is_object($this->mapper)) {
            throw new \RuntimeException(static::class . ' has no $table set.');
        }
        return $this->mapper;
    }

    /**
     * Insert a row through the builder or mapper and return its new ID.
     */
    protected function insertRow(array $data)
    {
        $this->guardWrite('insert');
        $store = $this->store();
        if ($store instanceof BuilderInterface) {
            return $store->insert($data)->execute();
        }
        return $store->create($data);
    }

    /**
     * Update the row with this ID through the builder or mapper.
     */
    protected function updateRow($id, array $data)
    {
        $this->guardWrite('update');
        $store = $this->store();
        if ($store instanceof BuilderInterface) {
            return $store->where('id', $id)->update($data)->execute();
        }
        return $store->update($id, $data);
    }

    /**
     * Get the database adapter instance.
     * @return MysqliAdapter|PdoMysqlAdapter|PdoSqliteAdapter|Sqlite3Adapter
     */
    public function getAdapter()
    {
        return $this->adapter;
    }
}
