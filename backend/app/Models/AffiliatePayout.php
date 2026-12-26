<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** affiliate-এর টাকা তোলা: requested → paid | rejected */
class AffiliatePayout extends Model
{
    public const REQUESTED = 'requested';
    public const PAID = 'paid';
    public const REJECTED = 'rejected';

    public const STATUSES = [self::REQUESTED => 'Requested', self::PAID => 'Paid', self::REJECTED => 'Rejected'];

    /** দেয়ার পদ্ধতি (wallet = কাস্টমারের store credit) */
    public const METHODS = ['bkash' => 'bKash', 'nagad' => 'Nagad', 'bank' => 'Bank', 'cash' => 'Cash', 'wallet' => 'Wallet (store credit)'];

    protected $fillable = ['affiliate_id', 'amount', 'method', 'account_no', 'status', 'reference', 'note', 'paid_at', 'paid_by'];

    protected $casts = ['amount' => 'decimal:2', 'paid_at' => 'datetime'];

    public function affiliate(): BelongsTo
    {
        return $this->belongsTo(Affiliate::class);
    }
}
