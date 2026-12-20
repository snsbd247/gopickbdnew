<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** SR দোকানে গেল: অর্ডার / অর্ডার নেই (কারণ) / দোকান বন্ধ */
class SrVisit extends Model
{
    public const RESULTS = ['ordered' => 'Order taken', 'no_order' => 'No order', 'closed' => 'Shop closed'];

    protected $guarded = ['id'];

    protected $casts = ['visited_at' => 'datetime'];

    public function sr(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sr_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function route(): BelongsTo
    {
        return $this->belongsTo(SrRoute::class, 'sr_route_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
