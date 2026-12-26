<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** স্টেটমেন্টের লাইন ↔ খাতার (cash/bank হিসাবের) লাইন */
class BankLineMatch extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['bank_statement_line_id', 'journal_line_id', 'is_auto', 'created_by'];

    protected $casts = ['is_auto' => 'boolean'];

    public function journalLine(): BelongsTo
    {
        return $this->belongsTo(JournalLine::class);
    }
}
