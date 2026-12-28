<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** মেয়াদের কাছাকাছি বা পেরোনো মাল কোম্পানিকে ফেরত; লাইনগুলো damage_records-এ (মডিউল pharmacy) */
class CompanyReturn extends Model
{
    public const SENT = 'sent';
    public const SETTLED = 'settled';

    public const AS = ['bill' => 'Taken off our bill', 'money' => 'Money back', 'none' => 'Company gave nothing'];

    protected $fillable = ['return_no', 'supplier_id', 'warehouse_id', 'status', 'value', 'received', 'settled_as', 'account_id', 'sent_on', 'settled_on', 'note', 'created_by'];

    protected $casts = ['value' => 'float', 'received' => 'float', 'sent_on' => 'date', 'settled_on' => 'date'];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class)->withoutGlobalScope('branch');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(DamageRecord::class);
    }

    public static function nextNumber(): string
    {
        $prefix = 'CR-'.now()->format('ym').'-';
        $last = static::where('return_no', 'like', $prefix.'%')->orderByRaw('length(return_no) desc, return_no desc')->value('return_no');

        return $prefix.str_pad((string) ($last ? (int) substr($last, strlen($prefix)) + 1 : 1), 4, '0', STR_PAD_LEFT);
    }
}
