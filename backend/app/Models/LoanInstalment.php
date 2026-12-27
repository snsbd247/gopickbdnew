<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoanInstalment extends Model
{
    protected $fillable = ['loan_id', 'seq', 'due_on', 'principal', 'interest', 'extra', 'paid_on', 'account_id', 'paid_by', 'reminded'];

    protected $casts = ['seq' => 'integer', 'due_on' => 'date', 'principal' => 'float', 'interest' => 'float', 'extra' => 'float', 'paid_on' => 'date', 'reminded' => 'integer'];

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function total(): float
    {
        return round($this->principal + $this->interest + $this->extra, 2);
    }
}
