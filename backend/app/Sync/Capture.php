<?php

namespace App\Sync;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * পাহারা + পরিবর্তনের নোট (sync_changes)।
 *
 * কনফ্লিক্ট হয় না কারণ প্রতিটা বদলানো-যায়-এমন সারির লেখক একজনই:
 * - শাখার PC: মাস্টার ডেটা (পণ্য, দাম, সেটিং...) বদলাতে পারে না; অন্য শাখার জিনিসও না।
 * - ক্লাউড: যে শাখার নিজের PC আছে, সেই শাখার অর্ডার/খরচ/সেশন... বদলায় না (দেখতে পারে)।
 * - নতুন সারি যেকোনো নোড যোগ করতে পারে — ID আলাদা ভাগে, নম্বরে শাখার কোড।
 */
class Capture
{
    private static ?array $deviceBranches = null;

    public static function flush(): void
    {
        self::$deviceBranches = null;
    }

    /** ক্লাউডে: যে শাখাগুলোর নিজের চালু PC আছে → device id */
    public static function deviceBranches(): array
    {
        if (self::$deviceBranches === null) {
            self::$deviceBranches = Node::isCloud()
                ? DB::table('sync_devices')->where('is_active', true)->whereNotNull('paired_at')->pluck('id', 'branch_id')->map(fn ($v) => (int) $v)->all()
                : [];
        }

        return self::$deviceBranches;
    }

    private static function guardOn(): bool
    {
        if (! Node::active() || Node::applying()) {
            return false;
        }

        // কনসোল (মাইগ্রেশন, কিউ, sync কমান্ড) — পাহারা নেই; টেস্টে আছে
        return ! app()->runningInConsole() || app()->runningUnitTests();
    }

    /**
     * @param  array<int, array>  $rows
     */
    public static function guard(string $t, array $rows, string $op, array $columns): void
    {
        if (! self::guardOn()) {
            return;
        }
        $kind = Tables::kind($t);
        if (Node::isLocal()) {
            if (in_array($t, Tables::ONLINE_ONLY, true)) {
                self::deny('This works online only (on the main site), not on the branch computer.');
            }
            if ($kind === 'master' || $kind === 'snapshot') {
                if ($op !== 'd' && Tables::ignorable($t, $columns)) {
                    return;
                }
                self::deny('This is changed on the main (online) site only. The branch computer gets it automatically.');
            }
            $mine = Node::branchId();
            foreach ($rows as $r) {
                [$b1, $b2] = Tables::branchOf($t, $r);
                if ($kind === 'dual' ? ($b1 !== $mine && $b2 !== $mine) : ($b1 !== null && $b1 !== $mine)) {
                    self::deny('This belongs to another branch.');
                }
            }

            return;
        }
        if (Node::isCloud() && $kind === 'branch') {
            $devices = self::deviceBranches();
            if ($devices === []) {
                return;
            }
            foreach ($rows as $r) {
                [$b] = Tables::branchOf($t, $r);
                if ($b !== null && isset($devices[$b])) {
                    $name = DB::table('branches')->where('id', $b)->value('name');
                    self::deny("Branch {$name} works on its own computer (offline sync). Make this change there — it reaches here automatically.");
                }
            }
        }
    }

    private static function deny(string $msg): never
    {
        throw new AuthorizationException($msg);
    }

    /**
     * এই নোডে কোন টেবিলের নোট রাখা হয়: ক্লাউডে সব row-synced; শাখার PC-তে শুধু শাখা/শেয়ার্ড (যা ক্লাউডে পাঠাতে হবে)।
     */
    public static function records(string $t): bool
    {
        $kind = Tables::kind($t);

        return match (true) {
            Node::isCloud() => Tables::rowSynced($t),
            Node::isLocal() => in_array($kind, ['shared', 'branch', 'dual'], true),
            default => false,
        };
    }

    /**
     * @param  int[]  $ids
     * @param  array<int, array>|null  $rows  মুছে ফেলার আগের সারি (শাখার ট্যাগের জন্য)
     */
    public static function record(string $t, array $ids, string $op, ?array $rows = null, ?int $origin = null): void
    {
        if ($ids === [] || ! Node::active() || ! self::records($t)) {
            return;
        }
        if ($rows === null) {
            $rows = array_map(fn ($r) => (array) $r, DB::table($t)->whereIn('id', $ids)->get()->all());
        }
        $byId = [];
        foreach ($rows as $r) {
            $byId[(int) ($r['id'] ?? 0)] = $r;
        }
        $now = now();
        $ins = [];
        foreach (array_unique($ids) as $id) {
            [$b1, $b2] = isset($byId[$id]) ? Tables::branchOf($t, $byId[$id]) : [null, null];
            $ins[] = ['tbl' => $t, 'row_id' => $id, 'op' => $op, 'branch_id' => $b1, 'branch2_id' => $b2, 'origin_device_id' => $origin, 'created_at' => $now];
        }
        foreach (array_chunk($ins, 500) as $chunk) {
            DB::table('sync_changes')->insert($chunk);
        }
    }
}
