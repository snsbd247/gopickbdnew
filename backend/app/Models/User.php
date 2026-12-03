<?php

namespace App\Models;

use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser, HasAvatar, HasName
{
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    public const TYPE_ADMIN = 'admin';
    public const TYPE_CUSTOMER = 'customer';
    public const TYPE_VENDOR = 'vendor'; // ফেজ ১৫ — /vendor প্যানেল

    /** অ্যাডমিন প্যানেলের রোল */
    public const ROLE_SUPER_ADMIN = 'super_admin';
    public const ROLE_MANAGER = 'manager';
    public const ROLE_ORDER_STAFF = 'order_staff';
    public const ROLE_CASHIER = 'cashier'; // শুধু POS (মালিকের অনুরোধ 2026-12-03)

    protected $fillable = [
        'name', 'email', 'phone', 'password', 'type', 'is_active',
        'email_verified_at', 'phone_verified_at',
    ];

    protected $hidden = ['password', 'remember_token'];

    /** DB ডিফল্টের সাথে মিল রেখে — নতুন তৈরি মডেলেও মান থাকবে */
    protected $attributes = [
        'type' => self::TYPE_CUSTOMER,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'is_platform_owner' => 'boolean',
        ];
    }

    public function customer(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Customer::class);
    }

    public function orders(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function addresses(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Address::class)->orderByDesc('is_default')->latest();
    }

    public function wishlistProducts(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'wishlists')->withPivot('created_at');
    }

    public function vendor(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Vendor::class);
    }

    public function isVendor(): bool
    {
        return $this->type === self::TYPE_VENDOR;
    }

    public function isAdmin(): bool
    {
        return $this->type === self::TYPE_ADMIN;
    }

    /** শুধু সক্রিয় অ্যাডমিন-টাইপ ইউজার Filament প্যানেলে ঢুকতে পারবে */
    public function getFilamentAvatarUrl(): ?string
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48"><circle cx="24" cy="24" r="24" fill="#8F1D4F"/>'
            .'<g fill="none" stroke="#fff" stroke-width="1.6" stroke-linecap="round"><path d="M14 36 C20 28 26 20 34 12"/></g>'
            .'<g fill="#fff"><path d="M19 30c-4-1-6-4-6-8 4 1 6 4 6 8z"/><path d="M23 25c-3-3-3-7-1-10 3 2 3 6 1 10z"/>'
            .'<path d="M27 20c0-4 2-7 5-8 1 3-1 6-5 8z"/><path d="M22 28c4 0 7-2 8-5-4-1-7 1-8 5z"/></g></svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        if (! $this->is_active) {
            return false;
        }
        // ভেন্ডর প্যানেল: ভেন্ডর-টাইপ ইউজার, মডিউল চালু থাকলে (অনুমোদনের আগেও ঢুকতে পারে — শুধু দেখার জন্য)
        if ($panel->getId() === 'vendor') {
            return $this->isVendor() && \App\Support\Modules::enabled('multivendor') && $this->vendor && in_array($this->vendor->status, ['pending', 'approved'], true);
        }

        return $this->isAdmin();
    }

    public function getFilamentName(): string
    {
        return $this->name;
    }

    /** ক্যাটালগ, কনটেন্ট আর সেটিংস ম্যানেজ করতে পারবে কিনা */
    public function canManageCatalog(): bool
    {
        return $this->hasAnyRole([self::ROLE_SUPER_ADMIN, self::ROLE_MANAGER]);
    }

    /** সফটওয়্যারের মালিক (ক্লায়েন্টের Super Admin-এর উপরে) — মডিউল চালু/বন্ধ করে। fillable নয়। */
    public function isPlatformOwner(): bool
    {
        return (bool) $this->is_platform_owner;
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(self::ROLE_SUPER_ADMIN);
    }
}
