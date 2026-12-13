<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** শাখা (Multi-branch মডিউল, plan.md §১৪.ছ) — এক বা একাধিক গুদাম, স্টাফ, নিজের অর্ডার/POS/খরচ/হিসাব/কর্মী */
class Branch extends Model
{
    protected $fillable = ['name', 'code', 'address', 'phone', 'invoice_note', 'is_head_office', 'is_active', 'cash_account_id', 'sort'];

    protected $casts = ['is_head_office' => 'boolean', 'is_active' => 'boolean'];

    protected $attributes = ['is_head_office' => false, 'is_active' => true, 'sort' => 0];

    protected static function booted(): void
    {
        static::saving(function (Branch $b) {
            $b->code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $b->code));
        });
        static::saved(fn () => \App\Support\Branches::flush());
    }

    public function warehouses(): HasMany
    {
        return $this->hasMany(Warehouse::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    public function cashAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'cash_account_id');
    }

    /** "Mirpur (MRP)" */
    public function label(): string
    {
        return $this->name.' ('.$this->code.')';
    }

    /** @return array<int, string> চালু শাখা: HO আগে */
    public static function options(): array
    {
        return self::where('is_active', true)->orderByDesc('is_head_office')->orderBy('sort')->orderBy('name')->pluck('name', 'id')->all();
    }
}
