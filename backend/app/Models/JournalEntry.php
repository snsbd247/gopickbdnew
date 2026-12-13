<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** একটা ভাউচার/জার্নাল এন্ট্রি (ফেজ ১০)। লাইনগুলোর ডেবিট = ক্রেডিট। */
class JournalEntry extends Model
{
    use \App\Models\Concerns\BelongsToBranch;
    public const TYPES = [
        'journal' => 'Journal', 'payment' => 'Payment voucher', 'receipt' => 'Receipt voucher', 'contra' => 'Contra',
        'auto' => 'Automatic', 'opening' => 'Opening balance', 'closing' => 'Year closing',
    ];

    /** হাতে দেয়া ভাউচার (বদলানো/মোছা যায়, লক তারিখের আগে নয়) */
    public const MANUAL = ['journal', 'payment', 'receipt', 'contra'];

    protected $fillable = [
        'branch_id', 'entry_no', 'entry_date', 'type', 'source_type', 'source_id', 'source_event', 'narration', 'total',
        'reversal_of_id', 'is_reversed', 'created_by',
    ];

    protected $casts = ['entry_date' => 'date', 'total' => 'decimal:2', 'is_reversed' => 'boolean'];

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }

    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reversal_of_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isManual(): bool
    {
        return in_array($this->type, self::MANUAL, true);
    }
}
