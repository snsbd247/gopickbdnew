<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** ভাড়া দেয়ার জিনিস (মডিউল rentals); বিক্রির প্রোডাক্ট নয়, তাই স্টক ছোঁয় না */
class RentalItem extends Model
{
    protected $fillable = ['name', 'code', 'qty', 'day_price', 'hour_price', 'deposit', 'is_active', 'note', 'created_by'];

    protected $casts = ['qty' => 'integer', 'day_price' => 'float', 'hour_price' => 'float', 'deposit' => 'float', 'is_active' => 'boolean'];

    protected $attributes = ['qty' => 1, 'is_active' => true, 'day_price' => 0, 'hour_price' => 0, 'deposit' => 0];

    public function lines(): HasMany
    {
        return $this->hasMany(RentalLine::class);
    }

    public function price(string $unit): float
    {
        return $unit === 'hour' ? $this->hour_price : $this->day_price;
    }

    public function label(): string
    {
        return $this->name.($this->code ? ' ('.$this->code.')' : '');
    }
}
