<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * ল্যান্ডিং পেজ — প্রোডাক্ট ডিটেইল পেজের সাথে কখনো মার্জ হবে না (CLAUDE.md অটল নিয়ম)।
 * একটা প্রোডাক্টের একাধিক ল্যান্ডিং পেজ থাকতে পারে।
 */
class LandingPage extends Model
{
    use SoftDeletes;

    public const DRAFT = 'draft';
    public const PUBLISHED = 'published';

    /** বিল্ডারের সেকশনের ধরন */
    public const SECTION_TYPES = ['hero', 'gallery', 'video', 'features', 'reviews', 'countdown', 'faq', 'rich_text', 'order_form', 'cta'];

    /** আপলোড করা ভিডিওর সর্বোচ্চ মাপ (KB) */
    public const MAX_VIDEO_KB = 51200;

    protected $fillable = [
        'product_id', 'title', 'slug', 'locale', 'sections', 'theme', 'packages', 'offer_price',
        'free_delivery', 'require_advance', 'countdown_ends_at', 'pixel_id',
        'seo_title', 'seo_description', 'og_image', 'status', 'published_at',
    ];

    protected $attributes = ['locale' => 'en', 'status' => self::DRAFT, 'free_delivery' => false, 'require_advance' => false];

    protected $casts = [
        'sections' => 'array',
        'theme' => 'array',
        'packages' => 'array',
        'offer_price' => 'decimal:2',
        'free_delivery' => 'boolean',
        'require_advance' => 'boolean',
        'countdown_ends_at' => 'datetime',
        'published_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(function (LandingPage $p) {
            $p->sections = self::heroImages($p->sections);
            if ($p->status === self::PUBLISHED && ! $p->published_at) {
                $p->published_at = now();
            }
        });
    }

    /** Hero-র পুরনো একক `image` → `images` তালিকা (v1.21.0 থেকে একাধিক ছবি) */
    public static function heroImages(?array $sections): ?array
    {
        return $sections === null ? null : array_map(function ($s) {
            if (($s['type'] ?? null) === 'hero' && array_key_exists('image', $s['data'] ?? [])) {
                $old = $s['data']['image'];
                unset($s['data']['image']);
                if ($old && empty($s['data']['images'])) {
                    $s['data']['images'] = [$old];
                }
            }

            return $s;
        }, $sections);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function visits(): HasMany
    {
        return $this->hasMany(LandingPageVisit::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function scopePublished(Builder $q): Builder
    {
        return $q->where('status', self::PUBLISHED);
    }

    /** ড্রাফট প্রিভিউ লিংকের টোকেন (শুধু অ্যাডমিন জানে) */
    public function previewToken(): string
    {
        return substr(hash_hmac('sha256', 'lp-preview|'.$this->id.'|'.$this->slug, (string) config('app.key')), 0, 24);
    }

    /** @return array<int, array{label:string, note:?string, qty:int, price:float, free_delivery:bool}> */
    public function cleanPackages(): array
    {
        return collect($this->packages ?? [])
            ->filter(fn ($p) => ! empty($p['label']) && (int) ($p['qty'] ?? 0) > 0 && (float) ($p['price'] ?? 0) > 0)
            ->map(fn ($p) => [
                'label' => (string) $p['label'],
                'note' => $p['note'] ?? null,
                'qty' => (int) $p['qty'],
                'price' => (float) $p['price'],
                'free_delivery' => (bool) ($p['free_delivery'] ?? false),
            ])->values()->all();
    }

    /** v1.39.0: English only — older pages saved as 'bn' also open in English */
    public function getLocaleAttribute(): string
    {
        return 'en';
    }
}
