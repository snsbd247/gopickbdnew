<?php

namespace App\Models\Concerns;

use App\Support\Branches;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** কর্মীর মাধ্যমে শাখা (হাজিরা, ছুটি, অগ্রিম, পে-স্লিপ) — অ্যাডমিনে স্টাফ শুধু নিজের শাখার কর্মীদেরগুলো দেখে */
trait ScopedByEmployee
{
    public static function bootScopedByEmployee(): void
    {
        static::addGlobalScope('branch', function (Builder $b) {
            if (($ids = Branches::filterIds()) !== null) {
                $b->whereIn($b->qualifyColumn('employee_id'), DB::table('employees')->select('id')->whereIn('branch_id', $ids));
            }
        });
    }
}
