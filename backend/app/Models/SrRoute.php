<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** SR-এর রুট: কোন দিন কোন দোকানগুলোতে যাবে (মডিউল field_sales) */
class SrRoute extends Model
{
    public const DAYS = ['sat' => 'Saturday', 'sun' => 'Sunday', 'mon' => 'Monday', 'tue' => 'Tuesday', 'wed' => 'Wednesday', 'thu' => 'Thursday', 'fri' => 'Friday'];

    protected $guarded = ['id'];

    protected $casts = ['days' => 'array', 'is_active' => 'boolean'];

    public function sr(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sr_id');
    }

    public function customers(): BelongsToMany
    {
        return $this->belongsToMany(Customer::class, 'sr_route_customers')->withPivot('sort')->orderByPivot('sort');
    }

    public function runsOn(string $day): bool
    {
        return empty($this->days) || in_array($day, $this->days, true);
    }
}
