<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** একবারে পণ্য বানানো (Production): কাঁচামাল স্টক থেকে বের, তৈরি পণ্য স্টকে */
class ProductionRun extends Model
{
    public const PAID_FROM = ['cash' => 'Cash', 'bkash' => 'bKash', 'nagad' => 'Nagad', 'bank' => 'Bank', 'unpaid' => 'Not paid yet (wages payable)'];

    protected $guarded = ['id'];

    protected $casts = [
        'qty' => 'float', 'made_on' => 'date', 'material_cost' => 'decimal:2', 'labour_cost' => 'decimal:2',
        'other_cost' => 'decimal:2', 'total_cost' => 'decimal:2', 'unit_cost' => 'decimal:2',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ProductionRunItem::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function productLabel(): string
    {
        return ($this->product?->name ?? 'Product').($this->variant ? ' ('.$this->variant->label().')' : '');
    }
}
