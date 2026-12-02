<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** এক মাসের বেতন (ফেজ ১৪): draft → approved (হিসাবে খরচ) → paid */
class PayrollRun extends Model
{
    public const STATUSES = ['draft' => 'Draft', 'approved' => 'Approved — to pay', 'paid' => 'Paid'];

    protected $fillable = ['month', 'status', 'working_days', 'total_net', 'paid_from_account_id', 'created_by', 'approved_at', 'paid_at'];

    protected $casts = ['total_net' => 'decimal:2', 'approved_at' => 'datetime', 'paid_at' => 'datetime'];

    /** DB ডিফল্টের সাথে মিল — নতুন মডেলেও মান থাকে */
    protected $attributes = ['status' => 'draft'];

    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class);
    }

    public function label(): string
    {
        return \Illuminate\Support\Carbon::parse($this->month.'-01')->format('F Y');
    }
}
