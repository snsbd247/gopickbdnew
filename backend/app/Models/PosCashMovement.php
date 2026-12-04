<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** শিফটের মাঝে ড্রয়ারে ক্যাশ রাখা/তোলা (খুচরা আনা, ব্যাংকে জমা, খরচ ইত্যাদি) */
class PosCashMovement extends Model
{
    protected $fillable = ['pos_session_id', 'type', 'amount', 'purpose', 'expense_id', 'reason', 'user_id'];

    protected $casts = ['amount' => 'decimal:2'];

    /**
     * কারণ → হিসাবে কোন অ্যাকাউন্টের সাথে যাবে (মালিকের অনুরোধ 2026-12-04)।
     * type => [purpose => [লেবেল, ChartOfAccounts system key (expense = খরচের ক্যাটাগরি থেকে)]]
     */
    public const PURPOSES = [
        'in' => [
            'bank' => ['Cash brought from the bank', 'bank'],
            'owner' => ['Owner put money in', 'capital'],
            'income' => ['Other income', 'other_income'],
        ],
        'out' => [
            'expense' => ['Paid an expense', null],
            'bank' => ['Deposited to the bank', 'bank'],
            'owner' => ['Owner took money', 'drawings'],
        ],
    ];

    public function purposeLabel(): ?string
    {
        return self::PURPOSES[$this->type][$this->purpose][0] ?? null;
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(PosSession::class, 'pos_session_id');
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }
}
