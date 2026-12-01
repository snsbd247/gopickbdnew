<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class DemoRecord extends Model
{
    public $timestamps = false;
    protected $fillable = ['record_type', 'record_id'];

    /** @param iterable<Model>|Model $models */
    public static function tag(iterable|Model $models): void
    {
        $rows = collect($models instanceof Model ? [$models] : $models)
            ->map(fn (Model $m) => ['record_type' => $m->getMorphClass(), 'record_id' => $m->getKey()])->all();
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('demo_records')->insertOrIgnore($chunk);
        }
    }

    public static function has(Model $m): bool
    {
        return DB::table('demo_records')->where('record_type', $m->getMorphClass())->where('record_id', $m->getKey())->exists();
    }

    /** @return array<int> */
    public static function idsOf(string $class): array
    {
        return DB::table('demo_records')->where('record_type', (new $class)->getMorphClass())->pluck('record_id')->all();
    }
}
