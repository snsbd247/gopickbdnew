<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** সাপ্লায়ারকে টাকা দেয়া (ফেজ ১০ — আগে শুধু purchases.paid বাড়ত, এখন প্রতিটা পেমেন্ট আলাদা লাইন) */
class SupplierPayment extends Model
{
    protected $fillable = ['supplier_id', 'purchase_id', 'paid_on', 'amount', 'account_id', 'reference', 'created_by', 'receipt_no', 'note'];

    protected $casts = ['paid_on' => 'date', 'amount' => 'decimal:2'];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** সাপ্লায়ার পেমেন্ট ভাউচারের নম্বর (v1.36.0) — PV-{শাখা}{yymm}-0001 */
    public static function nextReceiptNo(): string
    {
        $prefix = 'PV-'.\App\Sync\Node::tag().now()->format('ym').'-';
        $last = static::where('receipt_no', 'like', $prefix.'%')->orderByRaw('length(receipt_no) desc, receipt_no desc')->value('receipt_no');

        return $prefix.str_pad((string) ($last ? (int) substr($last, strlen($prefix)) + 1 : 1), 4, '0', STR_PAD_LEFT);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
