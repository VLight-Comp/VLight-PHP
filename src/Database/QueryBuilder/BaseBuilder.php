<?php
namespace VLight\Database\QueryBuilder;

use VLight\Database\Interfaces\BuilderInterface;

use function array_fill;
use function array_keys;
use function array_map;
use function array_merge;
use function array_values;
use function count;
use function func_get_args;
use function implode;
use function is_array;
use function is_object;
use function method_exists;

abstract class BaseBuilder implements BuilderInterface {
    /** Identifier quote character (` for MySQL, " for SQLite). */
    protected const QUOTE = '"';

    protected $table;
    protected $columns = ['*'];
    /** Columns a fresh query starts with (the model's $selectable). */
    protected $defaultColumns = ['*'];
    protected $wheres = []; // each entry: [column, operator, value, boolean('AND'|'OR'), hasPlaceholder]
    protected $bindings = [];
    protected $operation; // select|insert|update|delete|softDelete
    protected $pendingData = [];
    protected bool $withTrashed = false;

    protected ?bool $tableHasDeletedAtCache = null;

    public function __construct(protected $adapter, string $table, protected bool $useSoftDelete = false)
    {
        $this->table = $table;
    }

    public function table(string $table): BuilderInterface {
        if ($table !== $this->table) {
            $this->tableHasDeletedAtCache = null;
        }
        $this->table = $table;
        return $this;
    }

    /**
     * Columns every new query on this builder starts with (used for $selectable).
     */
    public function setDefaultColumns($columns): BuilderInterface {
        $this->defaultColumns = is_array($columns) ? array_values($columns) : [(string) $columns];
        $this->columns = $this->defaultColumns;
        return $this;
    }

    public function select($columns = ['*']): BuilderInterface {
        $this->columns = is_array($columns) ? $columns : func_get_args();
        $this->operation = 'select';
        return $this;
    }

    public function where($column, $value = null, $operator = "="): BuilderInterface {
        if (is_array($column)) {
            if (is_array($value)) {
                $cols = array_values($column);
                $vals = array_values($value);
                $count = min(count($cols), count($vals));
                for ($i = 0; $i < $count; $i++) {
                    $this->addWhere($cols[$i], '=', $vals[$i], 'AND');
                }
                return $this;
            }

            foreach ($column as $col => $val) {
                $this->addWhere($col, '=', $val, 'AND');
            }
            return $this;
        }

        if ($value === null && $operator !== null) {
            $value = $operator;
            $operator = '=';
        }
        if ($operator === null && $value !== null) {
            $operator = '=';
        }

        $this->addWhere($column, $operator, $value, 'AND');
        return $this;
    }

    public function orWhere($column, $value = null): BuilderInterface {
        if (is_array($column)) {
            if (is_array($value)) {
                $cols = array_values($column);
                $vals = array_values($value);
                $count = min(count($cols), count($vals));
                for ($i = 0; $i < $count; $i++) {
                    $this->addWhere($cols[$i], '=', $vals[$i], 'OR');
                }
                return $this;
            }

            foreach ($column as $col => $val) {
                $this->addWhere($col, '=', $val, 'OR');
            }
            return $this;
        }

        $this->addWhere($column, '=', $value, 'OR');
        return $this;
    }

    /** WHERE column IS NULL */
    public function whereNull(string $column): BuilderInterface {
        $this->wheres[] = [$column, 'IS NULL', null, 'AND', false];
        return $this;
    }

    /** WHERE column IS NOT NULL */
    public function whereNotNull(string $column): BuilderInterface {
        $this->wheres[] = [$column, 'IS NOT NULL', null, 'AND', false];
        return $this;
    }

    /**
     * Include soft-deleted rows in the next read (only matters with SoftDelete).
     */
    public function withTrashed(): BuilderInterface {
        $this->withTrashed = true;
        return $this;
    }

    /**
     * Only soft-deleted rows in the next read.
     */
    public function onlyTrashed(): BuilderInterface {
        $this->withTrashed = true;
        return $this->whereNotNull('deleted_at');
    }

    protected function addWhere($column, $operator, $value, string $boolean): void {
        $this->wheres[] = [$column, $operator, $value, $boolean, true];
        $this->bindings[] = $value;
    }

    protected function quote(string $identifier): string {
        $q = static::QUOTE;
        return $q . str_replace($q, $q . $q, $identifier) . $q;
    }

    /**
     * Build the WHERE clause. For reads on a SoftDelete model, rows with
     * deleted_at set are left out unless withTrashed() was called.
     */
    protected function compileWheres(bool $forRead = false): string {
        $parts = '';
        foreach ($this->wheres as $i => $w) {
            $prefix = $i === 0 ? '' : ' ' . ($w[3] ?? 'AND') . ' ';
            $parts .= $prefix . $this->quote((string) $w[0]) . ' ' . $w[1] . (($w[4] ?? true) ? ' ?' : '');
        }

        $hideTrashed = $forRead && $this->useSoftDelete && !$this->withTrashed && $this->tableHasDeletedAt();
        if ($hideTrashed) {
            $live = $this->quote('deleted_at') . ' IS NULL';
            return ' WHERE ' . ($parts === '' ? $live : "($parts) AND $live");
        }

        return $parts === '' ? '' : ' WHERE ' . $parts;
    }

    /**
     * Clear the query state so the next query on this instance starts fresh.
     */
    protected function reset(): void {
        $this->columns = $this->defaultColumns;
        $this->wheres = [];
        $this->bindings = [];
        $this->operation = null;
        $this->pendingData = [];
        $this->withTrashed = false;
    }

    public function toSql(): string {
        $op = $this->operation ?: 'select';
        $table = $this->quote($this->table);

        if ($op === 'select') {
            $cols = (count($this->columns) === 1 && $this->columns[0] === '*')
                ? '*'
                : implode(',', $this->columns);
            return "SELECT {$cols} FROM {$table}" . $this->compileWheres(true);
        }
        if ($op === 'insert') {
            $fields = array_map(fn($f) => $this->quote((string) $f), array_keys($this->pendingData));
            $placeholders = implode(',', array_fill(0, count($fields), '?'));
            return "INSERT INTO {$table} (" . implode(',', $fields) . ") VALUES ($placeholders)";
        }
        if ($op === 'update') {
            $set = implode(', ', array_map(fn($f) => $this->quote((string) $f) . ' = ?', array_keys($this->pendingData)));
            return "UPDATE {$table} SET {$set}" . $this->compileWheres();
        }
        if ($op === 'delete') {
            return "DELETE FROM {$table}" . $this->compileWheres();
        }
        if ($op === 'softDelete') {
            return "UPDATE {$table} SET " . $this->quote('deleted_at') . ' = ?' . $this->compileWheres();
        }
        return '';
    }

    /**
     * Check whether current table has deleted_at column.
     */
    protected function tableHasDeletedAt(): bool
    {
        if ($this->tableHasDeletedAtCache !== null) {
            return $this->tableHasDeletedAtCache;
        }
        try {
            $adapterClass = $this->adapter::class;
            if (stripos($adapterClass, 'sqlite') !== false) {
                $sql = "PRAGMA table_info(\"{$this->table}\")";
                $res = $this->adapter->query($sql);
                $rows = $this->adapter->fetchAll($res);
                foreach ($rows as $r) {
                    $name = $r['name'] ?? $r['Name'] ?? $r['field'] ?? $r['Field'] ?? null;
                    if ($name === 'deleted_at') {
                        $this->tableHasDeletedAtCache = true;
                        return true;
                    }
                }
            } else {
                $sql = "SHOW COLUMNS FROM `{$this->table}` LIKE 'deleted_at'";
                $res = $this->adapter->query($sql);
                $rows = $this->adapter->fetchAll($res);
                if (!empty($rows)) {
                    $this->tableHasDeletedAtCache = true;
                    return true;
                }
            }
        } catch (\Throwable) {
            $this->tableHasDeletedAtCache = false;
            return false;
        }

        $this->tableHasDeletedAtCache = false;
        return false;
    }

    /**
     * Helper to get current where bindings
     */
    public function getBindings(): array {
        return $this->bindings;
    }

    /**
     * Execute the current statement and return all records
     */
    public function fetchAll(): array
    {
        try {
            $result = $this->adapter->query($this->toSql(), $this->getBindings());
            return $this->adapter->fetchAll($result);
        } finally {
            $this->reset();
        }
    }

    /**
     * fetch() alias for convenience
     */
    public function fetch(string $type = 'assoc')
    {
        try {
            $result = $this->adapter->query($this->toSql(), $this->getBindings());
            return $this->adapter->fetch($result, $type);
        } finally {
            $this->reset();
        }
    }

    /**
     * fetch() alias for convenience getting the first record only
     */
    public function first(string $type = 'assoc')
    {
        $rows = $this->fetchAll();
        return $rows[0] ?? null;
    }

    /**
     * fetchAll alias
     */
    public function get(): array
    {
        return $this->fetchAll();
    }

    public function insert(array $data): BuilderInterface
    {
        $this->operation = 'insert';
        $this->pendingData = $data;
        return $this;
    }

    public function update(array $data): BuilderInterface
    {
        $this->operation = 'update';
        $this->pendingData = $data;
        return $this;
    }

    public function delete(): BuilderInterface
    {
        $this->operation = 'delete';
        return $this;
    }

    /**
     * Soft delete records (set deleted_at timestamp)
     * Can be called as:
     * - softDelete() - for chaining with where()->softDelete()->execute()
     * - softDelete($id) - for direct soft delete by ID
     * @param int|string|null $id Optional ID to soft delete directly
     * @return BuilderInterface|int
     */
    public function softDelete($id = null)
    {
        if ($id !== null) {
            return $this->softDeleteById($id);
        }

        $this->operation = 'softDelete';
        return $this;
    }

    /**
     * Soft delete by ID.
     * @param int|string $id
     */
    protected function softDeleteById($id): int
    {
        $this->assertHasDeletedAt();
        $sql = 'UPDATE ' . $this->quote($this->table) . ' SET ' . $this->quote('deleted_at') . ' = ? WHERE id = ?';
        return $this->affected($this->adapter->query($sql, [date('Y-m-d H:i:s'), $id]));
    }

    /**
     * Clear deleted_at for one ID.
     * @param int|string $id
     */
    public function restore($id): int
    {
        $sql = 'UPDATE ' . $this->quote($this->table) . ' SET ' . $this->quote('deleted_at') . ' = NULL WHERE id = ?';
        return $this->affected($this->adapter->query($sql, [$id]));
    }

    /**
     * Execute the built query. The builder is reset afterwards, even on error.
     * @return array|int|string|null
     */
    public function execute()
    {
        try {
            return $this->runExecute();
        } finally {
            $this->reset();
        }
    }

    /**
     * @return array|int|string|null
     */
    protected function runExecute()
    {
        $op = $this->operation ?: 'select';

        if ($op === 'select') {
            return $this->fetchAll();
        }
        if ($op === 'insert') {
            $this->adapter->query($this->toSql(), array_values($this->pendingData));
            return (string) $this->adapter->lastInsertId();
        }
        if ($op === 'update') {
            $bindings = array_merge(array_values($this->pendingData), $this->getBindings());
            return $this->affected($this->adapter->query($this->toSql(), $bindings));
        }
        if ($op === 'delete' && $this->useSoftDelete) {
            $op = 'softDelete';
            $this->operation = 'softDelete';
        }
        if ($op === 'delete') {
            return $this->affected($this->adapter->query($this->toSql(), $this->getBindings()));
        }
        if ($op === 'softDelete') {
            $this->assertHasDeletedAt();
            $bindings = array_merge([date('Y-m-d H:i:s')], $this->getBindings());
            return $this->affected($this->adapter->query($this->toSql(), $bindings));
        }
        return null;
    }

    protected function assertHasDeletedAt(): void
    {
        if (!$this->tableHasDeletedAt()) {
            throw new \RuntimeException("Table '{$this->table}' does not have 'deleted_at' column for soft delete.");
        }
    }

    /**
     * Rows affected by a write, when the driver reports it.
     */
    protected function affected($result): int
    {
        if (is_object($result) && method_exists($result, 'rowCount')) {
            return (int) $result->rowCount();
        }
        return 0;
    }
}
