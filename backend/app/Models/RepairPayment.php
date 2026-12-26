<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** মেরামতের অগ্রিম; ফেরত দিলে ঋণাত্মক */
class RepairPayment extends Model
{
    /** কোন পদ্ধতিতে নেয়া যায় */
    public const METHODS = ['cash' => 'Cash', 'card' => 'Card', 'bkash' => 'bKash', 'nagad' => 'Nagad', 'bank' => 'Bank transfer'];

    protected $fillable = ['repair_job_id', 'method', 'amount', 'reference', 'received_by'];

    protected $casts = ['amount' => 'float'];

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
