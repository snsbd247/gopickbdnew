<?php

namespace App\Models\Concerns;

use App\Models\Branch;
use App\Support\Branches;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * `branch_id` কলাম আছে এমন মডেল (অর্ডার, খরচ, POS, হিসাবের এন্ট্রি, কর্মী, পারচেজ, গুদাম)।
 * - তৈরি হওয়ার সময় শাখা না দিলে {@see Branches::currentId()} বা মডেলের নিজের নিয়ম ({@see branchForNew()})।
 * - অ্যাডমিনে স্টাফ শুধু নিজের শাখার রেকর্ড দেখে (global scope "branch")।
 */
trait BelongsToBranch
{
    public static function bootBelongsToBranch(): void
    {
        static::addGlobalScope('branch', function (Builder $b) {
            if (($ids = Branches::filterIds()) !== null) {
                $b->whereIn($b->qualifyColumn('branch_id'), $ids);
            }
        });
        static::creating(function ($m) {
            if (! $m->branch_id) {
                $m->branch_id = $m->branchForNew() ?? Branches::currentId();
            }
        });
    }

    /** মডেলের নিজের নিয়ম (যেমন গুদামের শাখা) — null হলে বর্তমান শাখা */
    public function branchForNew(): ?int
    {
        return null;
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
