<?php

namespace App\Sync;

use Illuminate\Support\Facades\DB;

/**
 * sync_changes (outbox) থেকে পাঠানোর মতো আইটেম বানানো।
 * একই সারির কয়েকটা বদল একটাই আইটেম (শেষ অবস্থা) — সারিটা সবসময় DB থেকে এখনকার রূপে পড়া হয়।
 * সদ্য লেখা নোট কয়েক সেকেন্ড অপেক্ষা করে (LAG) — চলমান transaction শেষ হওয়ার আগে cursor পেরিয়ে না যায়।
 */
class Changes
{
    public static int $lag = 5;

    /**
     * @param  callable(object): bool  $want
     * @return array{items: array, cursor: int, more: bool}
     */
    public static function read(int $after, int $limit, callable $want, bool $fromLocal): array
    {
        $rows = DB::table('sync_changes')->where('id', '>', $after)->orderBy('id')->limit($limit * 4)->get();
        $cut = now()->subSeconds(self::$lag);
        $cursor = $after;
        $picked = [];
        $stopped = false;
        foreach ($rows as $r) {
            if (self::$lag > 0 && $r->created_at !== null && \Illuminate\Support\Carbon::parse($r->created_at)->gt($cut)) {
                $stopped = true;
                break;
            }
            $cursor = (int) $r->id;
            if ($want($r)) {
                $picked[$r->tbl.':'.$r->row_id] = $r; // শেষটাই থাকে
            }
            if (count($picked) >= $limit) {
                break;
            }
        }
        $more = ! $stopped && (count($picked) >= $limit || $rows->count() === $limit * 4);

        return ['items' => self::materialize(array_values($picked), $fromLocal), 'cursor' => $cursor, 'more' => $more];
    }

    /** নোট → আইটেম (সারিসহ) */
    public static function materialize(array $changes, bool $fromLocal): array
    {
        $byTable = [];
        foreach ($changes as $c) {
            if ($c->op !== 'm') {
                $byTable[$c->tbl][] = (int) $c->row_id;
            }
        }
        $rows = [];
        foreach ($byTable as $t => $ids) {
            if (! Tables::rowSynced($t)) {
                continue;
            }
            foreach (array_chunk(array_unique($ids), 500) as $chunk) {
                foreach (DB::table($t)->whereIn('id', $chunk)->get() as $r) {
                    $rows[$t][(int) $r->id] = Tables::strip($t, (array) $r, $fromLocal);
                }
            }
        }
        $aliases = [];
        $mIds = array_map(fn ($c) => (int) $c->row_id, array_filter($changes, fn ($c) => $c->op === 'm'));
        if ($mIds) {
            $aliases = DB::table('sync_aliases')->where('tbl', 'customers')->whereIn('from_id', $mIds)->pluck('to_id', 'from_id')->all();
        }
        $items = [];
        foreach ($changes as $c) {
            $id = (int) $c->row_id;
            if ($c->op === 'm') {
                if (isset($aliases[$id])) {
                    $items[] = ['t' => 'customers', 'op' => 'm', 'id' => $id, 'to' => (int) $aliases[$id]];
                }
            } elseif (isset($rows[$c->tbl][$id])) {
                $items[] = ['t' => $c->tbl, 'op' => 'u', 'id' => $id, 'row' => $rows[$c->tbl][$id]];
            } elseif (Tables::rowSynced($c->tbl)) {
                $items[] = ['t' => $c->tbl, 'op' => 'd', 'id' => $id];
            }
        }

        return $items;
    }

    /** ক্লাউড → একটা শাখার PC: কোন নোটগুলো তার দরকার */
    public static function forDevice(int $deviceId, int $branchId): callable
    {
        return function (object $c) use ($deviceId, $branchId) {
            if ((int) $c->origin_device_id === $deviceId) {
                return false;
            }
            if ($c->op === 'm' || in_array($c->tbl, Tables::MASTER, true) || in_array($c->tbl, ['customers', 'stock_movements'], true)) {
                return true;
            }

            return (int) $c->branch_id === $branchId || (int) $c->branch2_id === $branchId;
        };
    }

    /** ছোট টেবিলের checksum (বদলালে পুরোটা আবার) */
    public static function snapshotRows(string $t): array
    {
        $q = DB::table($t);
        if ($t === 'settings') {
            $q->where('is_encrypted', false)->orderBy('group')->orderBy('key');
        } else {
            foreach (\Illuminate\Support\Facades\Schema::getColumnListing($t) as $c) {
                $q->orderBy($c);
            }
        }

        return array_map(fn ($r) => Tables::strip($t, (array) $r, false), $q->get()->all());
    }

    public static function checksums(): array
    {
        $out = [];
        foreach (Tables::SNAPSHOT as $t) {
            $out[$t] = md5(json_encode(self::snapshotRows($t)));
        }

        return $out;
    }
}
