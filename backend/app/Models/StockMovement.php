<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** স্টক লেজারের একটা লাইন (ফেজ ১১) — শুধু যোগ হয়, বদলায় না */
class StockMovement extends Model
{
    use \App\Models\Concerns\ScopedByWarehouse;
    public const UPDATED_AT = null;

    public const TYPES = [
        'opening' => 'Opening stock', 'purchase' => 'Purchase received', 'sale' => 'Sold (order)', 'sale_cancel' => 'Order cancelled / returned',
        'transfer_in' => 'Transfer in', 'transfer_out' => 'Transfer out', 'adjustment' => 'Adjustment', 'count' => 'Stock count',
        'manual' => 'Product edit / import', 'return' => 'Customer return', 'damage' => 'Damaged', 'supplier_return' => 'Returned to supplier',
        'production' => 'Made (production)', 'production_use' => 'Used in production', 'warranty' => 'Warranty replacement', 'repair' => 'Used in repair',
    ];

    protected $fillable = ['product_id', 'product_variant_id', 'warehouse_id', 'qty', 'affects_total', 'stock_after', 'type', 'reference_type', 'reference_id', 'unit_cost', 'note', 'created_by'];

    protected $casts = ['qty' => 'float', 'affects_total' => 'boolean', 'stock_after' => 'float', 'unit_cost' => 'decimal:2', 'created_at' => 'datetime'];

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

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
