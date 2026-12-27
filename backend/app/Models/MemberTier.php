<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** মেম্বারশিপের একটা ধাপ (Silver, Gold...) */
class MemberTier extends Model
{
    protected $fillable = ['name', 'min_spent', 'discount_percent'];

    protected $casts = ['min_spent' => 'float', 'discount_percent' => 'float'];

    public function members(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function percent(): string
    {
        return rtrim(rtrim(number_format($this->discount_percent, 2), '0'), '.').'%';
    }
}
