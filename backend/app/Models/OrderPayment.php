<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** অর্ডারের টাকা পাওয়া (POS: একাধিক পদ্ধতি, পরে বাকি আদায়)। অনলাইনের বিকাশ PGW থাকে `payments`-এ। */
class OrderPayment extends Model
{
    public const METHODS = ['cash' => 'Cash', 'card' => 'Card', 'bkash' => 'bKash', 'nagad' => 'Nagad', 'bank' => 'Bank transfer', 'wallet' => 'Wallet'];

    protected $fillable = ['order_id', 'pos_session_id', 'method', 'amount', 'tendered', 'reference', 'is_due_collection', 'received_by'];

    protected $casts = ['amount' => 'decimal:2', 'tendered' => 'decimal:2', 'is_due_collection' => 'boolean'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(PosSession::class, 'pos_session_id');
    }

    public function change(): float
    {
        return $this->tendered !== null ? max(0, round((float) $this->tendered - (float) $this->amount, 2)) : 0.0;
    }
}
