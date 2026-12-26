<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** ওয়ালেটের একটা লেনদেন — শুধু যোগ হয়, বদলায় না (ফেজ ১৩) */
class WalletTransaction extends Model
{
    public const UPDATED_AT = null;

    public const TYPES = [
        'refund' => 'Refund (return)', 'cashback' => 'Cashback', 'cashback_reversal' => 'Cashback taken back',
        'admin_credit' => 'Added by shop', 'admin_debit' => 'Removed by shop', 'order_payment' => 'Paid for order',
        'order_refund' => 'Order cancelled — money back', 'earning' => 'Sales earning', 'earning_reversal' => 'Returned sales taken back', 'commission' => 'Commission',
        'payout' => 'Paid out', 'payout_reversal' => 'Payout cancelled',
        'points_conversion' => 'Loyalty points converted',
        'gift_card' => 'Gift card added',
        'advance' => 'Advance payment (extra paid)',
        'affiliate' => 'Affiliate commission',
    ];

    protected $fillable = ['wallet_id', 'amount', 'balance_after', 'type', 'reference_type', 'reference_id', 'note', 'created_by'];

    protected $casts = ['amount' => 'decimal:2', 'balance_after' => 'decimal:2', 'created_at' => 'datetime'];

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
