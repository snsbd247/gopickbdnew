<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** POS কাউন্টার — একটা দোকান/গুদামের স্টক থেকে বিক্রি করে */
class PosTerminal extends Model
{
    protected $fillable = ['name', 'warehouse_id', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    protected $attributes = ['is_active' => true];

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(PosSession::class);
    }

    public function openSession(): ?PosSession
    {
        return $this->sessions()->whereNull('closed_at')->latest('id')->first();
    }
}
