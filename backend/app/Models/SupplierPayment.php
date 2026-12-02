<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** সাপ্লায়ারকে টাকা দেয়া (ফেজ ১০ — আগে শুধু purchases.paid বাড়ত, এখন প্রতিটা পেমেন্ট আলাদা লাইন) */
class SupplierPayment extends Model
{
    protected $fillable = ['supplier_id', 'purchase_id', 'paid_on', 'amount', 'account_id', 'reference', 'created_by'];

    protected $casts = ['paid_on' => 'date', 'amount' => 'decimal:2'];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
