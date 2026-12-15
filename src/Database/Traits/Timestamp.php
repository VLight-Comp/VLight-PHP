<?php
namespace VLight\Database\Traits;

/**
 * **Timestamp Trait**
 *
 * Fills created_at / updated_at when you write through the model.
 * Set `protected $timestamps = false;` on the model to turn it off.
 *
 * Example:
 *   $id = $post->saveWithTimestamps(['title' => 'Hello']);        // insert: both columns
 *   $post->saveWithTimestamps(['title' => 'Edited'], $id);        // update: updated_at only
 */
trait Timestamp
{
    /**
     * Return $data with timestamps added.
     *
     * @param array $data Row data.
     * @param bool $creating true for an insert (adds created_at if missing), false for an update.
     */
    public function touchTimestamps(array $data = [], bool $creating = true): array
    {
        if (!$this->shouldTimestamp()) {
            return $data;
        }

        $now = date('Y-m-d H:i:s');
        if ($creating && empty($data['created_at'])) {
            $data['created_at'] = $now;
        }
        $data['updated_at'] = $now;
        return $data;
    }

    /**
     * Insert (no $id) or update (with $id) a row, filling the timestamps.
     *
     * @param array $data Row data.
     * @param int|string|null $id Row to update; null inserts a new row.
     * @return mixed The new ID on insert, the driver result / affected rows on update.
     */
    public function saveWithTimestamps(array $data, $id = null)
    {
        if ($id === null) {
            return $this->insertRow($this->touchTimestamps($data, true));
        }
        return $this->updateRow($id, $this->touchTimestamps($data, false));
    }

    protected function shouldTimestamp(): bool
    {
        return property_exists($this, 'timestamps') ? (bool) $this->timestamps : true;
    }
}
