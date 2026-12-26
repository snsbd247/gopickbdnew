<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** অফার (মডিউল offers, v1.44.0) */
class Offer extends Model
{
    public const FLASH = 'flash';
    public const BOGO = 'bogo';
    public const COMBO = 'combo';
    public const GIFT = 'gift';

    public const TYPES = [self::FLASH => 'Flash sale', self::BOGO => 'Buy X get Y', self::COMBO => 'Combo', self::GIFT => 'Free gift'];

    public const CHANNELS = ['web' => 'Website & orders you create', 'pos' => 'POS & shop sales'];

    protected $fillable = ['name', 'type', 'is_active', 'starts_at', 'ends_at', 'channels', 'allow_coupon', 'product_id', 'product_variant_id', 'reward_product_id',
        'buy_qty', 'get_qty', 'percent', 'price', 'min_amount', 'items', 'limit_qty', 'sold_qty', 'orders_count', 'discount_given', 'created_by'];

    protected $casts = ['is_active' => 'boolean', 'allow_coupon' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'channels' => 'array', 'items' => 'array',
        'buy_qty' => 'float', 'get_qty' => 'float', 'percent' => 'float', 'price' => 'float', 'min_amount' => 'float', 'limit_qty' => 'float', 'sold_qty' => 'float', 'discount_given' => 'float'];

    protected static function booted(): void
    {
        $flush = fn () => app()->resolved(\App\Services\Marketing\Offers::class) ? app(\App\Services\Marketing\Offers::class)->flush() : null;
        static::saved($flush);
        static::deleted($flush);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function rewardProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'reward_product_id');
    }

    /** এখন চলছে (চালু + সময়ের ভেতরে) */
    public function scopeRunning(Builder $q): Builder
    {
        return $q->where('is_active', true)
            ->where(fn ($w) => $w->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($w) => $w->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }

    public function forChannel(string $ch): bool
    {
        return in_array($ch, $this->channels ?: ['web'], true);
    }

    public function state(): string
    {
        return match (true) {
            ! $this->is_active => 'off',
            $this->starts_at && $this->starts_at->isFuture() => 'scheduled',
            $this->ends_at && $this->ends_at->isPast() => 'ended',
            $this->type === self::FLASH && $this->limit_qty !== null && $this->sold_qty + 0.0005 >= $this->limit_qty => 'sold_out',
            default => 'running',
        };
    }

    public const STATES = ['running' => 'Running', 'scheduled' => 'Starts later', 'ended' => 'Ended', 'sold_out' => 'Sold out', 'off' => 'Off'];
}
