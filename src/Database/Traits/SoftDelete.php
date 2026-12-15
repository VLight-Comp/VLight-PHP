<?php

namespace VLight\Database\Traits;

/**
 * **SoftDelete Trait**
 *
 * This trait provides functionality to mark an object as deleted without actually removing it from the database.
 * 
 * It allows for soft deletion and restoration of the object.
 */
trait SoftDelete
{
    protected function checkColumns()
    {
        $adapter = $this->adapter ?? ($this->db ?? null);
        $table = $this->table ?? null;
        if (!$adapter || !$table) {
            throw new \RuntimeException("SoftDelete: Adapter or table not set in model.");
        }

        $adapterClass = $adapter::class;
        if (stripos($adapterClass, 'sqlite') !== false) {
            $sql = "PRAGMA table_info(\"{$table}\")";
            $res = $adapter->query($sql);
            $rows = $adapter->fetchAll($res);
            foreach ($rows as $r) {
                $name = $r['name'] ?? $r['Name'] ?? null;
                $type = strtolower($r['type'] ?? '');
                $nullable = !($r['notnull'] ?? 1);
                if ($name === 'deleted_at') {
                    if (!str_contains($type, 'date') && !str_contains($type, 'time')) {
                        throw new \RuntimeException("SoftDelete: 'deleted_at' column must be DATETIME or TIMESTAMP, got '$type'");
                    }
                    if (!$nullable) {
                        throw new \RuntimeException("SoftDelete: 'deleted_at' column must be nullable.");
                    }
                    return true;
                }
            }
        } else {
            $sql = "SHOW COLUMNS FROM `{$table}` LIKE 'deleted_at'";
            $res = $adapter->query($sql);
            $rows = $adapter->fetchAll($res);
            if (!empty($rows)) {
                $row = $rows[0];
                $type = strtolower($row['Type'] ?? '');
                $nullable = strtolower($row['Null'] ?? '') === 'yes';
                if (!str_contains($type, 'date') && !str_contains($type, 'time')) {
                    throw new \RuntimeException("SoftDelete: 'deleted_at' column must be DATETIME or TIMESTAMP, got '$type'");
                }
                if (!$nullable) {
                    throw new \RuntimeException("SoftDelete: 'deleted_at' column must be nullable.");
                }
                return true;
            }
        }
        throw new \RuntimeException("SoftDelete: 'deleted_at' column not found in table '{$table}'.");
    }

    /**
     * Soft-delete a row: set its deleted_at to now.
     *
     * - softDelete($id): by ID, returns the driver result / affected rows.
     * - softDelete(): builder only, chain it: $post->where(...)->softDelete()->execute()
     *   is the same as where(...)->delete()->execute() on a SoftDelete model.
     *
     * @param int|string|null $id
     * @return mixed
     */
    public function softDelete($id = null)
    {
        $this->guardWrite('softDelete');
        $store = $this->store();

        if ($id === null) {
            if ($store instanceof \VLight\Database\Interfaces\BuilderInterface) {
                return $store->softDelete();
            }
            throw new \InvalidArgumentException('softDelete() needs an ID with the mapper design.');
        }

        $this->checkColumns();
        return $store->softDelete($id);
    }

    /**
     * Restore a soft-deleted row: set its deleted_at back to NULL.
     *
     * @param int|string $id
     * @return mixed
     */
    public function restore($id)
    {
        $this->guardWrite('restore');
        $this->checkColumns();
        return $this->store()->restore($id);
    }

    /**
     * Whether the row with this ID is soft-deleted (false when it doesn't exist).
     *
     * @param int|string $id
     */
    public function isDeleted($id): bool
    {
        $this->checkColumns();
        $result = $this->adapter->query("SELECT deleted_at FROM {$this->table} WHERE id = ?", [$id]);
        $row = $this->adapter->fetch($result);
        return is_array($row) && ($row['deleted_at'] ?? null) !== null;
    }
}
