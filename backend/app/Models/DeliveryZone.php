<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Spatie\Translatable\HasTranslations;

/** ডেলিভারি চার্জ — মালিক অ্যাডমিন থেকে সেট করেন (কোডে কোনো পরিমাণ নেই) */
class DeliveryZone extends Model
{
    use HasTranslations;

    public const INSIDE_DHAKA = 'inside_dhaka';
    public const OUTSIDE_DHAKA = 'outside_dhaka';
    public const SUB_DHAKA = 'sub_dhaka';

    public array $translatable = ['name'];

    protected $fillable = ['name', 'area_type', 'charge', 'free_above', 'sort', 'is_active'];

    protected $attributes = ['is_active' => true, 'sort' => 0, 'charge' => 0];

    protected $casts = [
        'charge' => 'decimal:2',
        'free_above' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true)->orderBy('sort');
    }

    public function chargeFor(float $subtotal): float
    {
        if ($this->free_above !== null && (float) $this->free_above > 0 && $subtotal >= (float) $this->free_above) {
            return 0.0;
        }

        return (float) $this->charge;
    }
}
