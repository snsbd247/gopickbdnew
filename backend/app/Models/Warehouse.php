<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** গুদাম / দোকান (ফেজ ১১) */
class Warehouse extends Model
{
    use \App\Models\Concerns\BelongsToBranch;
    protected $fillable = ['branch_id', 'name', 'code', 'address', 'phone', 'is_default', 'is_active'];

    protected $casts = ['is_default' => 'boolean', 'is_active' => 'boolean'];

    protected $attributes = ['is_default' => false, 'is_active' => true];

    public function stocks(): HasMany
    {
        return $this->hasMany(WarehouseStock::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public static function options(): array
    {
        if (\App\Support\Branches::enabled()) { // শাখার কোডসহ: "Mirpur shop (MRP)"
            return self::with('branch:id,code')->where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get()
                ->mapWithKeys(fn (Warehouse $w) => [$w->id => $w->name.($w->branch ? ' ('.$w->branch->code.')' : '')])->all();
        }

        return self::where('is_active', true)->orderByDesc('is_default')->orderBy('name')->pluck('name', 'id')->all();
    }
}
