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
        'price', 'sale_price', 'wholesale_price', 'wholesale_min_qty', 'cost_price', 'stock', 'unit', 'sold_by_weight', 'qty_min', 'qty_step', 'scale_code', 'reorder_level', 'track_batches', 'track_serial', 'warranty_months', 'warranty_type', 'supplier_warranty_months', 'has_variants', 'weight_grams',
        'is_featured', 'require_advance', 'preorder', 'preorder_ships_on', 'status', 'sort', 'vendor_id', 'approval_status', 'approval_note', 'commission_type', 'commission_value', 'seo_title', 'seo_description', 'og_image',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'sale_price' => 'decimal:2',
        'cost_price' => 'decimal:2',
        'stock' => 'float',
        'reorder_level' => 'float',
        'sold_by_weight' => 'boolean',
        'track_serial' => 'boolean',
        'qty_min' => 'float',
        'qty_step' => 'float',
        'has_variants' => 'boolean',
        'is_featured' => 'boolean',
        'require_advance' => 'boolean',
        'preorder' => 'boolean',
        'preorder_ships_on' => 'date',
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

    /** রেসিপি (Production / BOM): ১টা বানাতে লাগে এমন কাঁচামাল */
    public function bomItems(): HasMany
    {
        return $this->hasMany(BomItem::class)->orderBy('sort');
    }

    /** কোন কোন তাকে (মডিউল locations) */
    public function locations(): HasMany
    {
        return $this->hasMany(ProductLocation::class);
    }

    /** ওষুধের তথ্য (মডিউল pharmacy) */
    public function medicine(): HasOne
    {
        return $this->hasOne(Medicine::class);
    }

    /** কোন গাড়িতে লাগে (মডিউল garage) */
    public function fitments(): HasMany
    {
        return $this->hasMany(ProductFitment::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('sort');
    }

    /** প্রোডাক্টের ডিটেইলস পেজ (v1.35.0): বিক্রি, কেনা আর স্টকের ইতিহাস */
    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function purchaseItems(): HasMany
    {
        return $this->hasMany(PurchaseItem::class);
    }

    public function warehouseStocks(): HasMany
    {
        return $this->hasMany(WarehouseStock::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /** কাস্টমার গ্রুপের নির্দিষ্ট দাম (v1.37.0) */
    public function groupPrices(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ProductGroupPrice::class);
    }

    public function serials(): HasMany
    {
        return $this->hasMany(ProductSerial::class);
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
    public function totalStock(): float
    {
        if ($this->has_variants) {
            return \App\Support\Qty::of($this->relationLoaded('variants')
                ? $this->variants->sum('stock')
                : $this->variants()->sum('stock'));
        }

        return \App\Support\Qty::of($this->stock);
    }

    /** ওজনে বিক্রি হয় কিনা (মডিউল চালু থাকলে) — plan.md §১৪.ঙ-ক */
    public function isWeighed(): bool
    {
        return \App\Support\Qty::weighed($this);
    }

    /** একক দেখানোর জন্য ("kg"); পিসে null */
    public function unitLabel(): ?string
    {
        return $this->unit && $this->unit !== 'pcs' ? $this->unit : null;
    }
}
