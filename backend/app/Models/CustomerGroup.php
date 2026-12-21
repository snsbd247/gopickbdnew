<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** কাস্টমার গ্রুপ (v1.37.0): দোকানের বিক্রিতে (New sale + POS) গ্রুপ ধরে দাম */
class CustomerGroup extends Model
{
    public const BASES = ['retail' => 'Retail price', 'wholesale' => 'Wholesale price', 'discount' => '% less than retail price'];

    protected $fillable = ['name', 'price_basis', 'discount_percent', 'is_default'];

    protected $casts = ['discount_percent' => 'decimal:2', 'is_default' => 'boolean'];

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function prices(): HasMany
    {
        return $this->hasMany(ProductGroupPrice::class);
    }

    public function ruleLabel(): string
    {
        return $this->price_basis === 'discount'
            ? rtrim(rtrim(number_format((float) $this->discount_percent, 2), '0'), '.').'% less than retail'
            : (self::BASES[$this->price_basis] ?? $this->price_basis);
    }

    public static function defaultId(): ?int
    {
        return static::where('is_default', true)->value('id');
    }
}
