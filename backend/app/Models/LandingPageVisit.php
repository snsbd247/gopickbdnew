<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class LandingPageVisit extends Model
{
    public $timestamps = false;

    protected $fillable = ['landing_page_id', 'date', 'visits'];

    protected $casts = ['date' => 'date'];

    /** দিনের গণনা এক বাড়ায় (race-safe upsert) */
    public static function hit(int $landingPageId): void
    {
        DB::table('landing_page_visits')->upsert(
            [['landing_page_id' => $landingPageId, 'date' => now()->toDateString(), 'visits' => 1]],
            ['landing_page_id', 'date'],
            ['visits' => DB::raw('visits + 1')],
        );
    }
}
