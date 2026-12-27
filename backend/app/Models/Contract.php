<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** সার্ভিস চুক্তি (AMC): নিজে থেকে বিল। garage = এক কোম্পানির সব জব কার্ড মাসে এক বিলে */
class Contract extends Model
{
    public const KINDS = ['fixed' => 'Fixed amount', 'garage' => 'Vehicles of a company (all job cards on one bill)'];

    public const EVERY = [1 => 'Every month', 3 => 'Every 3 months', 6 => 'Every 6 months', 12 => 'Every year'];

    public const STATES = ['active' => ['Active', 'green'], 'paused' => ['Paused', 'amber'], 'ended' => ['Ended', 'gray']];

    /** শেষের কত দিন আগে সতর্কতা */
    public const WARN_DAYS = 30;

    protected $fillable = ['contract_no', 'customer_id', 'kind', 'title', 'amount', 'every_months', 'bill_day', 'starts_on', 'ends_on', 'next_bill_on', 'status', 'sms_bill', 'terms', 'note', 'warehouse_id', 'warned_for', 'created_by'];

    protected $casts = ['amount' => 'float', 'every_months' => 'integer', 'bill_day' => 'integer', 'starts_on' => 'date', 'ends_on' => 'date', 'next_bill_on' => 'date', 'warned_for' => 'date', 'sms_bill' => 'boolean'];

    protected $attributes = ['status' => 'active', 'kind' => 'fixed', 'every_months' => 1, 'bill_day' => 1, 'amount' => 0];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function bills(): HasMany
    {
        return $this->hasMany(ContractBill::class)->orderByDesc('period_from');
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class);
    }

    public function endingSoon(): bool
    {
        return $this->status === 'active' && $this->ends_on && $this->ends_on->lte(today()->addDays(self::WARN_DAYS));
    }
}
