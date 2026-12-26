<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Affiliate / Reseller (মডিউল affiliate, v1.44.0) */
class Affiliate extends Model
{
    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';
    public const SUSPENDED = 'suspended';

    public const STATUSES = [self::PENDING => 'Waiting', self::APPROVED => 'Active', self::REJECTED => 'Rejected', self::SUSPENDED => 'Suspended'];

    public const PAYOUT_METHODS = ['bkash' => 'bKash', 'nagad' => 'Nagad', 'bank' => 'Bank'];

    protected $fillable = ['customer_id', 'code', 'status', 'rate', 'payout_method', 'payout_account', 'note', 'clicks', 'applied_at', 'approved_at', 'approved_by'];

    protected $casts = ['rate' => 'decimal:2', 'applied_at' => 'datetime', 'approved_at' => 'datetime', 'clicks' => 'integer'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function referrals(): HasMany
    {
        return $this->hasMany(AffiliateReferral::class);
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(AffiliatePayout::class);
    }
}
