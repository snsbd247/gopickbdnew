<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ভেন্ডরের টাকা তোলার অনুরোধ (ফেজ ১৫) — অনুরোধেই ওয়ালেট থেকে আটকে রাখা হয়, বাতিলে ফেরত */
class VendorPayout extends Model
{
    public const STATUSES = ['requested' => 'Requested', 'paid' => 'Paid', 'rejected' => 'Rejected'];

    protected $fillable = ['payout_no', 'vendor_id', 'amount', 'method', 'account', 'status', 'paid_from_account_id', 'reference', 'note', 'decided_at', 'decided_by'];

    protected $casts = ['amount' => 'decimal:2', 'decided_at' => 'datetime'];

    protected $attributes = ['status' => 'requested'];

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function paidFrom(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'paid_from_account_id');
    }

    public static function nextNumber(): string
    {
        $last = self::orderByDesc('id')->value('payout_no');

        return 'VP-'.str_pad((string) ($last ? (int) substr($last, 3) + 1 : 1), 5, '0', STR_PAD_LEFT);
    }
}
