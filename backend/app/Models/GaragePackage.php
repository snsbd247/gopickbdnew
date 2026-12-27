<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** সার্ভিস প্যাকেজ: এক চাপে কয়েকটা কাজ আর পার্টস */
class GaragePackage extends Model
{
    protected $fillable = ['name', 'works', 'parts', 'is_active'];

    protected $casts = ['works' => 'array', 'parts' => 'array', 'is_active' => 'boolean'];

    public function total(): float
    {
        return round(collect($this->works)->sum(fn ($w) => (float) ($w['price'] ?? 0)) + collect($this->parts)->sum(fn ($p) => (float) ($p['qty'] ?? 0) * (float) ($p['unit_price'] ?? 0)), 2);
    }
}
