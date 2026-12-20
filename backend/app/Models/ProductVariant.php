<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductVariant extends Model
{
    protected $fillable = ['product_id', 'sku', 'barcode', 'options', 'price', 'sale_price', 'wholesale_price', 'stock', 'sort'];

    protected $casts = [
        'options' => 'array',
        'stock' => 'float',
        'price' => 'decimal:2',
        'sale_price' => 'decimal:2',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** "Size: XL / Color: Red" */
    public function label(): string
    {
        return collect($this->options ?? [])
            ->map(fn ($v, $k) => ucfirst((string) $k).': '.$v)
            ->implode(' / ');
    }

    public function effectivePrice(): float
    {
        $base = $this->price !== null ? (float) $this->price : (float) $this->product->price;
        $sale = $this->sale_price !== null
            ? (float) $this->sale_price
            : ($this->price === null && $this->product->sale_price !== null ? (float) $this->product->sale_price : null);

        return ($sale !== null && $sale > 0 && $sale < $base) ? $sale : $base;
    }
}
