<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** কিস্তির চুক্তি (মডিউল emi); কিস্তিগুলো due_instalments-এ, শোধের হিসাব DueBook::plan() */
class EmiPlan extends Model
{
    protected $fillable = ['plan_no', 'order_id', 'customer_id', 'down_payment', 'financed', 'months', 'customer_nid', 'guarantor_name', 'guarantor_phone', 'guarantor_relation', 'guarantor_address', 'guarantor_nid',
        'photos', 'late_fee', 'grace_days', 'note', 'reminded_for', 'closed_at', 'created_by'];

    protected $casts = ['down_payment' => 'float', 'financed' => 'float', 'late_fee' => 'float', 'photos' => 'array', 'closed_at' => 'datetime', 'reminded_for' => 'date', 'customer_nid' => 'encrypted', 'guarantor_nid' => 'encrypted'];

    protected $hidden = ['customer_nid', 'guarantor_nid'];

    protected static function booted(): void
    {
        // ফর্মে বানানো path পাঠিয়ে অন্য private ফাইল (ব্যাকআপ, স্টাফের কাগজ) যেন খোলা না যায়
        static::saving(function (self $p) {
            $p->photos = array_values(array_filter((array) $p->photos, fn ($f) => is_string($f) && preg_match('#^emi/[A-Za-z0-9][A-Za-z0-9._-]*$#', $f))) ?: null;
        });
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class)->withoutGlobalScope('branch');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function fines(): HasMany
    {
        return $this->hasMany(EmiFine::class);
    }

    public static function nextNumber(): string
    {
        $prefix = 'EMI-'.now()->format('ym').'-';
        $last = static::where('plan_no', 'like', $prefix.'%')->orderByRaw('length(plan_no) desc, plan_no desc')->value('plan_no');

        return $prefix.str_pad((string) ($last ? (int) substr($last, strlen($prefix)) + 1 : 1), 4, '0', STR_PAD_LEFT);
    }
}
