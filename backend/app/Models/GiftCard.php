<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** গিফট কার্ড / ভাউচার (মডিউল gift_cards) — `App\Services\GiftCard\GiftCards` */
class GiftCard extends Model
{
    public const ACTIVE = 'active';
    public const REDEEMED = 'redeemed';
    public const DISABLED = 'disabled';

    public const STATUSES = [self::ACTIVE => 'Active', self::REDEEMED => 'Used', self::DISABLED => 'Disabled'];

    protected $guarded = ['id'];

    protected $casts = ['amount' => 'decimal:2', 'is_paid' => 'boolean', 'expires_at' => 'date', 'redeemed_at' => 'datetime'];

    /** ছাপার/দেখানোর রূপ: XXXX-XXXX-XXXX */
    public function pretty(): string
    {
        return implode('-', str_split($this->code, 4));
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->endOfDay()->isPast();
    }

    /** তালিকার অবস্থা: active / expired / redeemed / disabled */
    public function state(): string
    {
        return $this->status === self::ACTIVE && $this->isExpired() ? 'expired' : $this->status;
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'redeemed_customer_id');
    }

    public function redeemer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'redeemed_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
