<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** আপলোড করা ব্যাংক স্টেটমেন্ট (মডিউল bank_recon, v1.46.0) */
class BankStatement extends Model
{
    protected $fillable = ['account_id', 'date_from', 'date_to', 'closing_balance', 'file_name', 'created_by'];

    protected $casts = ['date_from' => 'date', 'date_to' => 'date', 'closing_balance' => 'float'];

    public function lines(): HasMany
    {
        return $this->hasMany(BankStatementLine::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
