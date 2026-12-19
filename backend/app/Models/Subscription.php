<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** সাবস্ক্রিপশন: একই অর্ডার নিয়মিত (মডিউল preorder) — `App\Services\Subscription\Subscriptions` */
class Subscription extends Model
{
    public const ACTIVE = 'active';
    public const PAUSED = 'paused';
    public const CANCELLED = 'cancelled';

    public const STATUSES = [self::ACTIVE => 'Active', self::PAUSED => 'Paused', self::CANCELLED => 'Cancelled'];

    public const EVERY = ['week' => 'Every week', '2weeks' => 'Every 2 weeks', 'month' => 'Every month'];

    protected $guarded = ['id'];

    protected $casts = ['items' => 'array', 'next_on' => 'date', 'last_run_at' => 'datetime', 'orders_count' => 'integer'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(DeliveryZone::class, 'delivery_zone_id');
    }

    public function fromOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'from_order_id');
    }

    public function lastOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'last_order_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }
}
