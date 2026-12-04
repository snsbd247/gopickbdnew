<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Chart of Accounts-এর একটা হিসাব (ফেজ ১০) */
class Account extends Model
{
    public const TYPES = [
        'asset' => 'Asset', 'liability' => 'Liability', 'equity' => 'Equity', 'income' => 'Income', 'expense' => 'Expense',
    ];

    /** কোন ধরনের হিসাবে ডেবিট বাড়লে ব্যালেন্স বাড়ে */
    public const DEBIT_NATURE = ['asset', 'expense'];

    protected $fillable = ['code', 'name', 'type', 'parent_id', 'is_group', 'is_cash_bank', 'system_key', 'is_active', 'description'];

    protected $casts = ['is_group' => 'boolean', 'is_cash_bank' => 'boolean', 'is_active' => 'boolean'];

    /** DB ডিফল্টের সাথে মিল — নতুন বানানো মডেলেও মান থাকে */
    protected $attributes = ['is_group' => false, 'is_cash_bank' => false, 'is_active' => true];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    /**
     * ডেবিট/ক্রেডিটের সহজ নাম (মালিক 2026-12-04: "ডেবিট মানে খরচ, ক্রেডিট মানে জমা";
     * আয় → ক্রেডিট, খরচ/পেমেন্ট → ডেবিট)। হিসাবের নিয়ম বদলায় না, শুধু স্ক্রিনের লেখা।
     *
     * @return array{debit: string, credit: string}
     */
    public const SIDE_WORDS = [
        'cash' => ['debit' => 'In (জমা)', 'credit' => 'Out (খরচ)'],
        'asset' => ['debit' => 'Added (বাড়লো)', 'credit' => 'Reduced (কমলো)'],
        'expense' => ['debit' => 'Spent (খরচ)', 'credit' => 'Reversed (ফেরত)'],
        'income' => ['debit' => 'Reduced (কমলো)', 'credit' => 'Earned (আয়)'],
        'liability' => ['debit' => 'Paid (পরিশোধ)', 'credit' => 'Owed (দেনা)'],
        'equity' => ['debit' => 'Taken out (তোলা)', 'credit' => 'Put in (মূলধন)'],
    ];

    public function sideWords(): array
    {
        return self::SIDE_WORDS[$this->is_cash_bank ? 'cash' : $this->type] ?? ['debit' => 'Debit', 'credit' => 'Credit'];
    }

    public function isDebitNature(): bool
    {
        return in_array($this->type, self::DEBIT_NATURE, true);
    }

    public function scopePostable($q)
    {
        return $q->where('is_group', false)->where('is_active', true);
    }

    /** @return array<int, string> ফর্মের Select-এর জন্য: ক্যাশ/বিকাশ/ব্যাংক হিসাব */
    public static function cashBankOptions(): array
    {
        app(\App\Services\Accounting\ChartOfAccounts::class)->ensure();

        return self::postable()->where('is_cash_bank', true)->orderBy('code')->get()->mapWithKeys(fn (self $a) => [$a->id => $a->name])->all();
    }

    public function label(): string
    {
        return $this->code.' · '.$this->name;
    }
}
