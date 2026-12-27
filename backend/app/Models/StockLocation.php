<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** একটা তাক (মডিউল locations, plan.md §১৪.ঠ-৪) */
class StockLocation extends Model
{
    use \App\Models\Concerns\ScopedByWarehouse;

    protected $fillable = ['warehouse_id', 'room', 'rack', 'shelf', 'code', 'note', 'sort'];

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ProductLocation::class);
    }

    /** "Room 1 · Rack A · Shelf 3" */
    public function place(): string
    {
        $w = fn (?string $v, string $word) => $v === null || $v === '' ? null : (preg_match('/^[\p{L}]?\d*$|^[A-Za-z]{1,2}$/u', $v) ? $word.' '.$v : $v);

        return collect([$w($this->room, 'Room'), $w($this->rack, 'Rack'), $w($this->shelf, 'Shelf')])->filter()->implode(' · ');
    }

    /** স্টিকারের বারকোড — পণ্যের কোডের সাথে মিলবে না */
    public function barcode(): string
    {
        return 'LOC-'.$this->id;
    }
}
