<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** ক্যাশিয়ারের শিফট: খোলা (শুরুর ক্যাশ) → বিক্রি → বন্ধ (গোনা ক্যাশ, পার্থক্য) */
class PosSession extends Model
{
    use \App\Models\Concerns\BelongsToBranch;

    /** কাউন্টারের শাখা */
    public function branchForNew(): ?int
    {
        return $this->pos_terminal_id ? PosTerminal::withoutGlobalScope('branch')->whereKey($this->pos_terminal_id)->value('branch_id') : null;
    }
    protected $fillable = ['branch_id', 'pos_terminal_id', 'user_id', 'opened_at', 'opening_cash', 'closed_at', 'expected_cash', 'closing_cash', 'difference', 'note'];

    protected $casts = [
        'opened_at' => 'datetime', 'closed_at' => 'datetime',
        'opening_cash' => 'decimal:2', 'expected_cash' => 'decimal:2', 'closing_cash' => 'decimal:2', 'difference' => 'decimal:2',
    ];

    public function terminal(): BelongsTo
    {
        return $this->belongsTo(PosTerminal::class, 'pos_terminal_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(OrderPayment::class);
    }

    public function cashMovements(): HasMany
    {
        return $this->hasMany(PosCashMovement::class);
    }

    public function isOpen(): bool
    {
        return $this->closed_at === null;
    }
}
