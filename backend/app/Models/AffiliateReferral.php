<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** একটা অর্ডারের affiliate কমিশন: pending (ডেলিভারির অপেক্ষা) → earned (ফেরতের সময় চলছে) → available (তোলা যায়) | cancelled */
class AffiliateReferral extends Model
{
    public const PENDING = 'pending';
    public const EARNED = 'earned';
    public const AVAILABLE = 'available';
    public const CANCELLED = 'cancelled';

    public const STATUSES = [self::PENDING => 'Waiting for delivery', self::EARNED => 'Delivered (return time)', self::AVAILABLE => 'Available', self::CANCELLED => 'Cancelled'];

    protected $fillable = ['affiliate_id', 'order_id', 'base_amount', 'amount', 'status', 'earned_at', 'available_at'];

    protected $casts = ['base_amount' => 'decimal:2', 'amount' => 'decimal:2', 'earned_at' => 'datetime', 'available_at' => 'datetime'];

    public function affiliate(): BelongsTo
    {
        return $this->belongsTo(Affiliate::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
