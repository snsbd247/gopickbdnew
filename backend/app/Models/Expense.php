<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Expense extends Model
{
    public const METHODS = ['cash' => 'Cash', 'bkash' => 'bKash', 'bank' => 'Bank', 'card' => 'Card', 'other' => 'Other'];

    protected $fillable = ['expense_category_id', 'expense_date', 'amount', 'method', 'account_id', 'reference', 'note', 'created_by'];

    protected $casts = ['expense_date' => 'date', 'amount' => 'decimal:2'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
