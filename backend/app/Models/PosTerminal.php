<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** POS কাউন্টার — একটা দোকান/গুদামের স্টক থেকে বিক্রি করে */
class PosTerminal extends Model
{
    use \App\Models\Concerns\BelongsToBranch;

    /** কাউন্টার যে গুদামের, সেই শাখার (গুদাম বদলালে শাখাও) */
    public function branchForNew(): ?int
    {
        return $this->warehouse_id ? Warehouse::withoutGlobalScope('branch')->whereKey($this->warehouse_id)->value('branch_id') : null;
    }

    protected static function booted(): void
    {
        static::saving(function (PosTerminal $t) {
            if ($t->isDirty('warehouse_id') && ($b = $t->branchForNew())) {
                $t->branch_id = $b;
            }
        });
    }
    protected $fillable = ['branch_id', 'name', 'warehouse_id', 'is_active'];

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
