<?php

namespace App\Models\Concerns;

use App\Support\Branches;
use Illuminate\Database\Eloquent\Builder;

/**
 * গুদামের মাধ্যমে শাখা (স্টক নড়াচড়া, গণনা, ব্যাচ, ট্রান্সফার) — অ্যাডমিনে স্টাফ শুধু নিজের শাখার গুদামেরগুলো দেখে।
 * মডেল চাইলে {@see $branchWarehouseColumns} দিয়ে একাধিক কলাম দিতে পারে (ট্রান্সফার: from বা to)।
 */
trait ScopedByWarehouse
{
    public static function bootScopedByWarehouse(): void
    {
        static::addGlobalScope('branch', function (Builder $b) {
            if (($wh = Branches::filterWarehouseIds()) === null) {
                return;
            }
            $cols = property_exists(static::class, 'branchWarehouseColumns') ? static::$branchWarehouseColumns : ['warehouse_id'];
            $b->where(function (Builder $q) use ($cols, $wh, $b) {
                foreach ($cols as $c) {
                    $q->orWhereIn($b->qualifyColumn($c), $wh ?: [0]);
                }
            });
        });
    }
}
