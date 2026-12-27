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
    public const ROLE_SHAREHOLDER = 'shareholder'; // শুধু দেখবে, কিছু বদলাতে পারবে না (plan.md §১৪.ঙ-খ)

    public const ROLE_CASHIER = 'cashier'; // শুধু POS (মালিকের অনুরোধ 2026-12-03)

    public const ROLE_SR = 'sr'; // ফিল্ড সেলস রিপ্রেজেন্টেটিভ — শুধু "My route" (মডিউল field_sales, v1.32.0)
    public const ROLE_MECHANIC = 'mechanic'; // গ্যারেজের মিস্ত্রি — শুধু "My work", দাম দেখে না (মডিউল garage, v1.50.0)
    public const ROLE_RIDER = 'rider'; // নিজের ডেলিভারি রাইডার — শুধু "My deliveries" (মডিউল riders, v1.28.0)

    protected $fillable = [
        'name', 'email', 'phone', 'avatar', 'password', 'type', 'is_active',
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
            'is_developer' => 'boolean',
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

    /** Multi-branch: স্টাফ কোন শাখা(গুলো)র */
    public function branches(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Branch::class);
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
    /** টপবার/মেনুর ছবি: আপলোড করা ছবি, না থাকলে নামের প্রথম অক্ষর (থিমের মূল রঙের গোল) */
    public function getFilamentAvatarUrl(): ?string
    {
        if ($this->avatar) {
            return \Illuminate\Support\Facades\Storage::disk('public')->url($this->avatar);
        }
        $letter = htmlspecialchars(mb_strtoupper(mb_substr(trim((string) $this->name) ?: '?', 0, 1)), ENT_QUOTES | ENT_XML1);
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48"><circle cx="24" cy="24" r="24" fill="'.e(\App\Services\Theme\ThemeColors::adminBrand()).'"/>'
            .'<text x="24" y="31" text-anchor="middle" font-family="Arial,Helvetica,sans-serif" font-size="21" font-weight="700" fill="#fff">'.$letter.'</text></svg>';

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

    /** ব্যবসার পেজ (রিপোর্ট, স্টক, হিসাব, ক্যাটালগ…) দেখতে পারবে কিনা — ম্যানেজাররা আর Shareholder (শুধু দেখা) */
    public function canViewBusiness(): bool
    {
        return $this->canManageCatalog() || $this->hasRole(self::ROLE_SHAREHOLDER);
    }

    /** সফটওয়্যারের মালিক (ক্লায়েন্টের Super Admin-এর উপরে; স্টাফ লিস্টে লুকানো)। v1.38.0 থেকে মডিউল/মেয়াদ শুধু Developer। fillable নয়। */
    public function isPlatformOwner(): bool
    {
        return (bool) $this->is_platform_owner;
    }

    /**
     * Developer (v1.38.0) — সবার উপরে: বাকিরা যা পারে সব + মডিউল চালু/বন্ধ + সাবস্ক্রিপশনের মেয়াদ; মেয়াদ শেষেও ঢুকতে পারে।
     * Platform owner আর Super Admin এই দুটো পারে না। শুধু `php artisan app:developer` দিয়ে দেয়া যায়। fillable নয়।
     */
    public function isDeveloper(): bool
    {
        return (bool) $this->is_developer;
    }

    /** টপবার/প্রোফাইলে দেখানো রোলের নাম */
    public function roleLabel(): string
    {
        if ($this->isDeveloper()) {
            return 'Developer';
        }
        if ($this->isPlatformOwner()) {
            return 'Platform Owner';
        }

        return (string) \Illuminate\Support\Str::of($this->getRoleNames()->first() ?? ($this->isVendor() ? 'seller' : 'staff'))->replace('_', ' ')->title();
    }

    /** Developer ইউজার শুধু অন্য Developer দেখে — স্টাফ লিস্ট, বাছাইয়ের ড্রপডাউন সব জায়গায় লুকানো (মালিক 2026-12-22) */
    public function scopeVisibleToStaff(\Illuminate\Database\Eloquent\Builder $q): \Illuminate\Database\Eloquent\Builder
    {
        return auth()->user()?->isDeveloper() ? $q : $q->where('is_developer', false);
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(self::ROLE_SUPER_ADMIN);
    }
}
