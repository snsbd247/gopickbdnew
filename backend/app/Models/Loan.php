<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** নেয়া ঋণ (মডিউল loans); টাকার হিসাব খাতায় */
class Loan extends Model
{
    public const KINDS = ['bank' => 'Bank or finance company', 'person' => 'Person or business'];

    public const METHODS = ['reducing' => 'On the money left (most banks)', 'flat' => 'Flat, on the full loan'];

    protected $fillable = ['loan_no', 'kind', 'lender', 'reference', 'principal', 'rate', 'method', 'months', 'starts_on', 'first_due_on', 'is_opening', 'account_id', 'fee', 'note', 'closed_at', 'created_by'];

    protected $casts = ['principal' => 'float', 'rate' => 'float', 'months' => 'integer', 'starts_on' => 'date', 'first_due_on' => 'date', 'is_opening' => 'boolean', 'fee' => 'float', 'closed_at' => 'datetime'];

    public function instalments(): HasMany
    {
        return $this->hasMany(LoanInstalment::class)->orderBy('seq');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** আসল টাকা কত বাকি */
    public function left(): float
    {
        return round((float) $this->instalments->whereNull('paid_on')->sum('principal'), 2);
    }

    public function next(): ?LoanInstalment
    {
        return $this->instalments->firstWhere('paid_on', null);
    }

    /** @return array{0:string, 1:string} */
    public function state(): array
    {
        $n = $this->next();

        return match (true) { ! $n => ['Paid off', 'green'], $n->due_on->lt(today()) => ['Late', 'red'], default => ['Running', 'blue'] };
    }
}
