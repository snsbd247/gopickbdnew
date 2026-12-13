<?php

namespace App\Sync;

use Illuminate\Database\Eloquent\Builder;

/**
 * সব Eloquent লেখা এখান দিয়ে যায় (model save, bulk update/delete, increment) — সিংক চালু থাকলেই বসে
 * (AppServiceProvider)। লেখার আগে পাহারা (কে বদলাতে পারে), পরে sync_changes-এ নোট।
 * cPanel-এ MySQL trigger বানানোর অনুমতি নেই, তাই trigger-এর বদলে এই পথ।
 */
class SyncBuilder extends Builder
{
    private function syncTable(): ?string
    {
        if (! Node::active() || Node::applying()) {
            return null;
        }
        $t = $this->model->getTable();

        return Tables::kind($t) !== null || in_array($t, Tables::ONLINE_ONLY, true) ? $t : null;
    }

    /** লেখার আগে যে সারিগুলো ধরা পড়বে */
    private function targetRows(): array
    {
        $q = (clone $this)->toBase();
        $q->columns = null;

        return array_map(fn ($r) => (array) $r, $q->get([$this->model->getTable().'.*'])->all());
    }

    public function insertGetId(array $values, $sequence = null)
    {
        $t = $this->syncTable();
        if ($t === null) {
            return $this->toBase()->insertGetId($values, $sequence);
        }
        Capture::guard($t, [$values], 'i', array_keys($values));
        $id = $this->toBase()->insertGetId($values, $sequence);
        Capture::record($t, [(int) $id], 'u');

        return $id;
    }

    public function insert(array $values)
    {
        $t = $this->syncTable();
        if ($t === null) {
            return $this->toBase()->insert($values);
        }
        $rows = is_array(reset($values)) ? $values : [$values];
        Capture::guard($t, $rows, 'i', array_keys(reset($rows) ?: []));
        $ok = $this->toBase()->insert($values);
        Capture::record($t, array_values(array_filter(array_map(fn ($r) => (int) ($r['id'] ?? 0), $rows))), 'u');

        return $ok;
    }

    public function update(array $values)
    {
        return $this->captured(array_keys($values), fn () => parent::update($values));
    }

    public function increment($column, $amount = 1, array $extra = [])
    {
        return $this->captured(array_merge([(string) $column], array_keys($extra)), fn () => parent::increment($column, $amount, $extra));
    }

    public function decrement($column, $amount = 1, array $extra = [])
    {
        return $this->captured(array_merge([(string) $column], array_keys($extra)), fn () => parent::decrement($column, $amount, $extra));
    }

    public function touch($column = null)
    {
        return $this->captured([$column ?? 'updated_at'], fn () => parent::touch($column));
    }

    public function upsert(array $values, $uniqueBy, $update = null)
    {
        $t = $this->syncTable();
        if ($t !== null) {
            throw new \LogicException("Bulk upsert on synced table {$t} is not supported while offline sync is on.");
        }

        return parent::upsert($values, $uniqueBy, $update);
    }

    public function delete()
    {
        if (isset($this->onDelete)) { // soft delete → update(deleted_at) — উপরে ধরা পড়ে
            return parent::delete();
        }

        return $this->removed(fn () => $this->toBase()->delete());
    }

    public function forceDelete()
    {
        return $this->removed(fn () => $this->query->delete());
    }

    private function captured(array $columns, callable $run)
    {
        $t = $this->syncTable();
        if ($t === null || Tables::ignorable($t, $columns)) {
            return $run();
        }
        $rows = $this->targetRows();
        if ($rows === []) {
            return $run();
        }
        Capture::guard($t, $rows, 'u', $columns);
        $n = $run();
        Capture::record($t, array_map(fn ($r) => (int) $r['id'], $rows), 'u');

        return $n;
    }

    private function removed(callable $run)
    {
        $t = $this->syncTable();
        if ($t === null) {
            return $run();
        }
        $rows = $this->targetRows();
        if ($rows === []) {
            return $run();
        }
        Capture::guard($t, $rows, 'd', []);
        $n = $run();
        Capture::record($t, array_map(fn ($r) => (int) $r['id'], $rows), 'd', $rows);

        return $n;
    }
}
