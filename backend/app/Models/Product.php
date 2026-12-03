<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Translatable\HasTranslations;

class Product extends Model
{
    use HasFactory, HasTranslations, SoftDeletes;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_ARCHIVED = 'archived';

    public array $translatable = ['name', 'short_description', 'description', 'seo_title', 'seo_description'];

    protected $fillable = [
        'category_id', 'brand_id', 'name', 'slug', 'sku', 'barcode', 'short_description', 'description',
        'price', 'sale_price', 'cost_price', 'stock', 'reorder_level', 'track_batches', 'has_variants', 'weight_grams',
        'is_featured', 'require_advance', 'status', 'sort', 'vendor_id', 'approval_status', 'approval_note', 'commission_type', 'commission_value', 'seo_title', 'seo_description', 'og_image',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'sale_price' => 'decimal:2',
        'cost_price' => 'decimal:2',
        'has_variants' => 'boolean',
        'is_featured' => 'boolean',
        'require_advance' => 'boolean',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort');
    }

    public function mainImage(): HasOne
    {
        return $this->hasOne(ProductImage::class)->orderBy('sort');
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('sort');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function approvedReviews(): HasMany
    {
        return $this->hasMany(Review::class)->where('status', Review::STATUS_APPROVED);
    }

    /**
     * স্টোরফ্রন্টে দেখানোর যোগ্য প্রোডাক্ট।
     * ভেন্ডরের প্রোডাক্ট (ফেজ ১৫): অনুমোদিত, ভেন্ডর অনুমোদিত, আর Multi-vendor মডিউল চালু থাকলেই।
     */
    public function scopeVisible(Builder $q): Builder
    {
        $q->where('products.status', self::STATUS_ACTIVE)
            ->where('products.approval_status', 'approved')
            ->whereHas('category', fn (Builder $c) => $c->where('is_active', true));

        return \App\Support\Modules::enabled('multivendor')
            ? $q->where(fn (Builder $v) => $v->whereNull('products.vendor_id')
                ->orWhereIn('products.vendor_id', Vendor::where('status', 'approved')->select('id')))
            : $q->whereNull('products.vendor_id');
    }

    /** কাস্টমার যে দাম দেবে (সেল দাম থাকলে সেটা) */
    public function effectivePrice(): float
    {
        $sale = $this->sale_price !== null ? (float) $this->sale_price : null;

        return ($sale !== null && $sale > 0 && $sale < (float) $this->price) ? $sale : (float) $this->price;
    }

    public function isOnSale(): bool
    {
        return $this->effectivePrice() < (float) $this->price;
    }

    public function discountPercent(): int
    {
        if (! $this->isOnSale() || (float) $this->price <= 0) {
            return 0;
        }

        return (int) round((1 - $this->effectivePrice() / (float) $this->price) * 100);
    }

    /** ভ্যারিয়েন্ট থাকলে ভ্যারিয়েন্টের স্টকের যোগফল */
    public function totalStock(): int
    {
        if ($this->has_variants) {
            return (int) ($this->relationLoaded('variants')
                ? $this->variants->sum('stock')
                : $this->variants()->sum('stock'));
        }

        return (int) $this->stock;
    }
}
