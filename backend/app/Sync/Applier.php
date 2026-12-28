<?php

namespace App\Sync;

use Illuminate\Support\Facades\DB;

/**
 * অন্য নোড থেকে আসা পরিবর্তন বসানো — একই জিনিস দুবার এলেও ফল একই (idempotent)।
 *
 * আইটেম: ['t' => টেবিল, 'id' => id, 'op' => 'u'|'d'|'m', 'row' => [...]?, 'to' => id (মার্জে)]
 *
 * - ক্লাউডে (শাখার PC থেকে push): শুধু ওই শাখার জিনিস / শেয়ার্ড টেবিল নেয়; মাস্টার ডেটা নেয় না।
 *   কাস্টমার একই ফোনে আগে থেকে থাকলে মার্জ (alias) — পরে PC-কেও জানানো হয়।
 *   বসানো পরিবর্তন sync_changes-এ (origin = PC) — যাতে অন্য PC-গুলো পায়, কিন্তু পাঠানো PC নিজে না।
 * - শাখার PC-তে (pull): ক্লাউড যা দেয় তাই বসে (ক্লাউডই সত্য), শুধু নিজে-হিসাব-করা কলাম বাদে।
 * - স্টক লেজারের নতুন লাইন বসলে সেই নোডের গুদামের স্টক/মোট স্টক সেই পরিমাণে বদলায় (একবারই)।
 */
class Applier
{
    /** @var array<int, array{tbl:?string,row_id:?int,kind:string,message:string,payload:?array}> */
    public array $issues = [];

    /** @var array<int, array{from:int,to:int}> নতুন কাস্টমার মার্জ */
    public array $merges = [];

    public int $applied = 0;

    private array $customerAlias = [];

    /** @param  int|null  $device  ক্লাউডে: কোন PC পাঠিয়েছে; null = শাখার PC-তে pull */
    public function __construct(private ?int $device = null, private ?int $deviceBranch = null) {}

    public function apply(array $items): self
    {
        $items = array_values(array_filter($items, fn ($i) => is_array($i) && isset($i['t'], $i['op']) && (isset($i['id']) || $i['op'] === 'm')));
        $rank = array_flip(Tables::ORDER);
        usort($items, fn ($a, $b) => [($a['op'] === 'd') ? 1 : 0, $rank[$a['t']] ?? 999] <=> [($b['op'] === 'd') ? 1 : 0, $rank[$b['t']] ?? 999]);

        // একই ব্যাচের মা-সারি (শাখা খুঁজতে)
        $batch = [];
        foreach ($items as $i) {
            if ($i['op'] === 'u' && isset($i['row'])) {
                $batch[$i['t']][(int) $i['id']] = $i['row'];
            }
        }
        if ($this->device) {
            $this->customerAlias = DB::table('sync_aliases')->where('tbl', 'customers')->pluck('to_id', 'from_id')->map(fn ($v) => (int) $v)->all();
        }

        Node::whileApplying(function () use ($items, $batch) {
            DB::transaction(function () use ($items, $batch) {
                DB::statement('SET FOREIGN_KEY_CHECKS=0');
                try {
                    foreach ($items as $i) {
                        if ($i['op'] === 'u') {
                            // একটা সারির ভুলে পুরো ব্যাচ আটকে না থাকে — সমস্যা হিসেবে জমা, বাকিগুলো বসে
                            try {
                                DB::transaction(fn () => $this->upsert($i['t'], (int) $i['id'], (array) ($i['row'] ?? []), $batch));
                            } catch (\Illuminate\Database\QueryException $e) {
                                $this->issue($i['t'], (int) $i['id'], 'db_error', $e->getMessage(), (array) ($i['row'] ?? []));
                            }
                        } elseif ($i['op'] === 'm' && ! $this->device) {
                            Merger::customer((int) $i['id'], (int) $i['to']);
                            $this->applied++;
                        }
                    }
                } finally {
                    DB::statement('SET FOREIGN_KEY_CHECKS=1');
                }
                foreach ($items as $i) {
                    if ($i['op'] === 'd') {
                        try {
                            DB::transaction(fn () => $this->delete($i['t'], (int) $i['id']));
                        } catch (\Illuminate\Database\QueryException $e) {
                            $this->issue($i['t'], (int) $i['id'], 'db_error', $e->getMessage());
                        }
                    }
                }
            });
        });

        return $this;
    }

    private function issue(?string $t, ?int $id, string $kind, string $msg, ?array $payload = null): void
    {
        $this->issues[] = ['tbl' => $t, 'row_id' => $id, 'kind' => $kind, 'message' => mb_substr($msg, 0, 500), 'payload' => $payload];
    }

    /** ক্লাউডে: এই PC কি এই সারি লিখতে পারে? */
    private function allowedFromDevice(string $t, array $row, array $batch): bool
    {
        $kind = Tables::kind($t);
        if ($kind === 'shared') {
            return true;
        }
        if ($kind !== 'branch' && $kind !== 'dual') {
            return false; // মাস্টার/স্ন্যাপশট/অজানা — শাখার PC বদলায় না
        }
        [$b1, $b2] = Tables::branchOf($t, $row, $batch);

        return $kind === 'dual' ? in_array($this->deviceBranch, [$b1, $b2], true) : $b1 === $this->deviceBranch;
    }

    private function upsert(string $t, int $id, array $row, array $batch): void
    {
        if (! Tables::rowSynced($t)) {
            $this->issue($t, $id, 'unknown_table', "Table {$t} is not synced.");

            return;
        }
        $fromDevice = $this->device !== null;
        $row = Tables::strip($t, $row, $fromDevice);
        if (! $fromDevice) {
            // ক্লাউড থেকে আসা: এই PC-র নিজের হিসাবের কলাম (স্টক) রেখে দিই
            foreach (Tables::DERIVED[$t] ?? [] as $c) {
                if ($c !== 'updated_at') {
                    unset($row[$c]);
                }
            }
        }
        $cols = Tables::columns($t);
        $row = array_intersect_key($row, array_flip($cols));
        $row['id'] = $id;

        if ($fromDevice) {
            $row = $this->translateCustomers($t, $row);
            if (! $this->allowedFromDevice($t, $row, $batch)) {
                $this->issue($t, $id, 'not_allowed', "This computer cannot change {$t} #{$id} (master data or another branch).");

                return;
            }
        }

        $old = DB::table($t)->where('id', $id)->first();
        $old = $old ? (array) $old : null;

        // একই id-তে অন্য শাখার / অন্য কাস্টমারের সারি থাকলে কখনো ওভাররাইট নয়
        if ($old && $fromDevice && ($why = $this->clash($t, $old, $row))) {
            $this->issue($t, $id, 'id_clash', "{$t} #{$id}: {$why} — skipped.", $row);

            return;
        }
        if ($t === 'customers' && ! $this->customerUpsert($id, $row, $old)) {
            return;
        }
        if ($old && $fromDevice && ! $this->newerOrEqual($t, $old, $row)) {
            return; // পুরনো সংস্করণ — বাদ (শেষ লেখাই থাকে)
        }
        if ($old && $t === 'stock_transfers' && ! $this->forwardStatus($old['status'] ?? null, $row['status'] ?? null)) {
            return;
        }
        if ($old && $t === 'stock_movements') {
            return; // লেজার শুধু যোগ হয়
        }
        if ($old && $t === 'journal_entries' && ($old['is_reversed'] ?? false)) {
            $row['is_reversed'] = 1; // উল্টানো থেকে ফেরে না
        }

        // অন্য unique কলামে (নম্বর) অন্য সারির সাথে মিল? — হওয়ার কথা নয় (শাখার কোড), তবু চুপচাপ ওভাররাইট নয়
        if (! $old && ($clash = $this->uniqueClash($t, $id, $row))) {
            $this->issue($t, $id, 'duplicate', "{$t} #{$id}: {$clash} already used by another record — skipped.", $row);

            return;
        }

        if ($old) {
            $upd = $row;
            unset($upd['id']);
            if ($upd !== []) {
                DB::table($t)->where('id', $id)->update($upd);
            }
        } else {
            DB::table($t)->insert($row);
        }
        $this->applied++;

        if (! $old && $t === 'stock_movements') {
            Effects::stockMovement($row);
        }
        if ($fromDevice && $t === 'orders') {
            Effects::customerCounters($old, $row);
        }
        if ($fromDevice) {
            Capture::record($t, [$id], 'u', [$row], $this->device);
        }
    }

    private function delete(string $t, int $id): void
    {
        if (! Tables::rowSynced($t) || $t === 'stock_movements') {
            return;
        }
        $old = DB::table($t)->where('id', $id)->first();
        if (! $old) {
            return;
        }
        $old = (array) $old;
        // শেয়ার্ড টেবিলে (কাস্টমার, জার্নাল...) শাখার PC শুধু নিজের শাখার সারি মুছতে পারে
        if ($this->device && (! $this->allowedFromDevice($t, $old, []) || (Tables::kind($t) === 'shared' && Tables::branchOf($t, $old)[0] !== $this->deviceBranch))) {
            $this->issue($t, $id, 'not_allowed', "This computer cannot delete {$t} #{$id}.");

            return;
        }
        DB::table($t)->where('id', $id)->delete();
        $this->applied++;
        if ($this->device) {
            Capture::record($t, [$id], 'd', [$old], $this->device);
        }
    }

    private function clash(string $t, array $old, array $row): ?string
    {
        $kind = Tables::kind($t);
        if ($kind === 'branch' || $kind === 'dual') {
            return $this->allowedFromDevice($t, $old, []) ? null : 'the same id here belongs to another branch';
        }
        if ($t === 'customers') {
            return ($old['phone'] ?? null) !== ($row['phone'] ?? null) ? 'the same id here is a different customer' : null;
        }
        if (isset(Tables::SHARED_BRANCH[$t])) {
            [$b] = Tables::branchOf($t, $old);

            return $b !== null && $b !== $this->deviceBranch ? 'the same id here belongs to another branch' : null;
        }

        return null;
    }

    private function newerOrEqual(string $t, array $old, array $row): bool
    {
        if (! isset($old['updated_at'], $row['updated_at'])) {
            return true;
        }

        return strtotime((string) $row['updated_at']) >= strtotime((string) $old['updated_at']);
    }

    private function forwardStatus(?string $from, ?string $to): bool
    {
        $rank = ['draft' => 0, 'pending' => 0, 'in_transit' => 1, 'completed' => 2, 'cancelled' => 2];

        return ($rank[$to] ?? 0) >= ($rank[$from] ?? 0);
    }

    /** কাস্টমার: একই ফোনে অন্য id থাকলে মার্জ (ক্লাউডে), শাখার PC-তে ক্লাউডের সারিই আসল */
    private function customerUpsert(int $id, array &$row, ?array $old): bool
    {
        $phone = $row['phone'] ?? null;
        if ($phone === null) {
            return true;
        }
        $other = DB::table('customers')->where('phone', $phone)->where('id', '!=', $id)->value('id');
        if (! $other) {
            return true;
        }
        $other = (int) $other;
        if ($this->device) {
            // ক্লাউডে আগে থেকে আছে → PC-র কাস্টমার ওটার সাথে এক; এই সারি বসবে না
            DB::table('sync_aliases')->insertOrIgnore(['tbl' => 'customers', 'from_id' => $id, 'to_id' => $other, 'created_at' => now()]);
            $this->customerAlias[$id] = $other;
            $this->merges[] = ['from' => $id, 'to' => $other];
            DB::table('sync_changes')->insert(['tbl' => 'customers', 'row_id' => $id, 'op' => 'm', 'origin_device_id' => null, 'created_at' => now()]);
            // নামটা আগে খালি/ডিফল্ট থাকলে PC-রটা নিই
            $cur = DB::table('customers')->where('id', $other)->first();
            if ($cur && in_array($cur->name, ['', 'Customer'], true) && ! empty($row['name'])) {
                DB::table('customers')->where('id', $other)->update(['name' => $row['name'], 'updated_at' => now()]);
                Capture::record('customers', [$other], 'u', null, $this->device);
            }

            return false;
        }
        // শাখার PC: নিজের বানানো একই-ফোনের কাস্টমার ক্লাউডের সারিতে মিলিয়ে দিই
        Merger::customer($other, $id);

        return true;
    }

    private function translateCustomers(string $t, array $row): array
    {
        $col = Tables::CUSTOMER_REFS[$t] ?? null;
        if ($col && isset($row[$col]) && isset($this->customerAlias[(int) $row[$col]])) {
            $row[$col] = $this->customerAlias[(int) $row[$col]];
        }

        return $row;
    }

    private static array $uniques = [];

    /** id ছাড়া অন্য unique কলামে মিল */
    private function uniqueClash(string $t, int $id, array $row): ?string
    {
        if (! isset(self::$uniques[$t])) {
            self::$uniques[$t] = [];
            foreach (DB::select('SELECT INDEX_NAME, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) c FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND NON_UNIQUE = 0 AND INDEX_NAME != "PRIMARY" GROUP BY INDEX_NAME', [$t]) as $ix) {
                self::$uniques[$t][] = explode(',', $ix->c);
            }
        }
        foreach (self::$uniques[$t] as $cols) {
            $q = DB::table($t)->where('id', '!=', $id);
            foreach ($cols as $c) {
                if (! array_key_exists($c, $row) || $row[$c] === null) {
                    continue 2;
                }
                $q->where($c, $row[$c]);
            }
            if ($q->exists()) {
                return implode('+', $cols);
            }
        }

        return null;
    }
}
