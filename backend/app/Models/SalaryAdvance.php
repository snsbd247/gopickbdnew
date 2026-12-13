<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** বেতনের অগ্রিম / লোন — কিস্তিতে বেতন থেকে কাটে (ফেজ ১৪) */
class SalaryAdvance extends Model
{
    use \App\Models\Concerns\ScopedByEmployee;
    protected $fillable = ['employee_id', 'given_on', 'amount', 'installment', 'remaining', 'account_id', 'note', 'status', 'created_by'];

    protected $casts = ['given_on' => 'date', 'amount' => 'decimal:2', 'installment' => 'decimal:2', 'remaining' => 'decimal:2'];

    /** DB ডিফল্টের সাথে মিল — নতুন মডেলেও মান থাকে */
    protected $attributes = ['status' => 'open'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
