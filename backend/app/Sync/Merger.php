<?php

namespace App\Sync;

use Illuminate\Support\Facades\DB;

/** একই ফোনের দুই কাস্টমার এক করা: সব রেফারেন্স আসল id-তে, পুরনোটা মুছে যায় */
class Merger
{
    public static function customer(int $from, int $to): void
    {
        if ($from === $to || ! DB::table('customers')->where('id', $from)->exists()) {
            return;
        }
        foreach (Tables::CUSTOMER_REFS as $t => $col) {
            if (! \Illuminate\Support\Facades\Schema::hasTable($t)) {
                continue;
            }
            $ids = DB::table($t)->where($col, $from)->pluck('id')->map(fn ($v) => (int) $v)->all();
            if ($ids === []) {
                continue;
            }
            DB::table($t)->whereIn('id', $ids)->update([$col => $to]);
            // শাখার PC-তে: বদলানো সারিগুলো ক্লাউডেও যাক (অর্ডার ইত্যাদি এই শাখার)
            if (Node::isLocal() && Capture::records($t)) {
                Capture::record($t, $ids, 'u');
            }
        }
        DB::table('wallets')->where('owner_type', (new \App\Models\Customer)->getMorphClass())->where('owner_id', $from)->update(['owner_id' => $to]);
        DB::table('customers')->where('id', $from)->delete();
    }
}
