<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['purchase_id', 'product_id', 'product_variant_id', 'description', 'qty', 'unit_cost', 'line_total', 'batch_no', 'expiry_date', 'serials', 'auto_serial', 'mrp', 'pack'];

    protected $casts = ['qty' => 'float', 'unit_cost' => 'decimal:2', 'line_total' => 'decimal:2', 'expiry_date' => 'date', 'auto_serial' => 'boolean', 'mrp' => 'float', 'pack' => 'array'];

    protected static function booted(): void
    {
        // ওষুধ বক্স/পাতা ধরে লেখা হলে পিস, দাম আর MRP সার্ভারেই হিসাব হয় (মডিউল pharmacy)
        static::saving(fn (PurchaseItem $i) => $i->pack && \App\Services\Pharmacy\Pharmacy::on() ? \App\Services\Pharmacy\Pharmacy::fillPack($i) : null);
    }

    /** এক এককের আসল দাম (বোনাস আর ছাড় ধরে; unit_cost দুই ঘরে গোল করা) */
    public function eachCost(): float
    {
        return $this->pack && (float) $this->qty > 0 ? (float) $this->line_total / (float) $this->qty : (float) $this->unit_cost;
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }
}
