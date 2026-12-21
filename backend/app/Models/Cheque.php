<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** বিক্রির চেক (v1.37.0): পাস না হওয়া পর্যন্ত বিল বাকি; Cleared হলে টাকা জমা (ব্যাংক), Bounced হলে বাকিই থাকে */
class Cheque extends Model
{
    public const STATUSES = ['pending' => 'Pending', 'cleared' => 'Cleared', 'bounced' => 'Bounced'];

    protected $fillable = ['order_id', 'customer_id', 'cheque_no', 'bank_name', 'cheque_date', 'amount', 'status', 'settled_at', 'receipt_no', 'note', 'created_by', 'settled_by'];

    protected $casts = ['cheque_date' => 'date', 'amount' => 'decimal:2', 'settled_at' => 'datetime'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class)->withoutGlobalScope('branch');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
