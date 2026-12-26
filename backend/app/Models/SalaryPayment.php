<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** একটা স্টাফকে দেয়া বেতনের এক কিস্তি (v1.43.0) — পুরো বা আংশিক */
class SalaryPayment extends Model
{
    use \App\Models\Concerns\ScopedByEmployee;

    public const METHODS = ['cash' => 'Cash', 'bkash' => 'bKash', 'bank' => 'Bank'];

    protected $fillable = ['payslip_id', 'employee_id', 'amount', 'paid_on', 'method', 'account_id', 'reference', 'note', 'created_by'];

    protected $casts = ['amount' => 'decimal:2', 'paid_on' => 'date'];

    public function payslip(): BelongsTo
    {
        return $this->belongsTo(Payslip::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
