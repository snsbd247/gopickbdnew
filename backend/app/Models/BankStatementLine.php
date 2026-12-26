<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** স্টেটমেন্টের এক লাইন: + = ব্যাংকে ঢুকেছে, − = বেরিয়েছে */
class BankStatementLine extends Model
{
    public $timestamps = false;

    protected $fillable = ['bank_statement_id', 'account_id', 'line_date', 'description', 'amount'];

    protected $casts = ['line_date' => 'date', 'amount' => 'float'];

    public function statement(): BelongsTo
    {
        return $this->belongsTo(BankStatement::class, 'bank_statement_id');
    }

    public function matches(): HasMany
    {
        return $this->hasMany(BankLineMatch::class);
    }
}
