<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** ভেন্ডর (ফেজ ১৫) — নিজের লগইন (users.type = vendor), /vendor প্যানেল */
class Vendor extends Model
{
    public const STATUSES = ['pending' => 'Waiting for approval', 'approved' => 'Approved', 'suspended' => 'Suspended', 'rejected' => 'Rejected'];
    public const PAYOUT_METHODS = ['bkash' => 'bKash', 'nagad' => 'Nagad', 'bank' => 'Bank transfer'];

    protected $fillable = [
        'user_id', 'shop_name', 'slug', 'phone', 'email', 'address', 'logo', 'description', 'nid', 'trade_license', 'status',
        'commission_type', 'commission_value', 'payout_method', 'payout_account', 'payout_details', 'admin_note', 'approved_at', 'approved_by',
    ];

    protected $casts = ['commission_value' => 'decimal:2', 'approved_at' => 'datetime',
        // ব্যক্তিগত/টাকার তথ্য DB-তে encrypted (নিরাপত্তা অডিট)
        'nid' => 'encrypted', 'payout_account' => 'encrypted', 'payout_details' => 'encrypted'];

    protected $attributes = ['status' => 'pending'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function earnings(): HasMany
    {
        return $this->hasMany(VendorEarning::class);
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(VendorPayout::class);
    }

    public function wallet(): MorphOne
    {
        return $this->morphOne(Wallet::class, 'owner');
    }

    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }

    public function logoUrl(): ?string
    {
        return $this->logo ? (Str::startsWith($this->logo, ['http', '/']) ? $this->logo : Storage::disk('public')->url($this->logo)) : null;
    }

    public static function uniqueSlug(string $name, ?int $ignore = null): string
    {
        $base = Str::slug($name) ?: 'shop';
        $slug = $base;
        $n = 2;
        while (self::where('slug', $slug)->when($ignore, fn ($q) => $q->whereKeyNot($ignore))->exists()) {
            $slug = $base.'-'.$n++;
        }

        return $slug;
    }
}
