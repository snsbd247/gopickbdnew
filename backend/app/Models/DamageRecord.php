<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** নষ্ট মাল (ফেজ ১২): গুদামে নষ্ট বা রিটার্নে নষ্ট পাওয়া — আর তার নিষ্পত্তি */
class DamageRecord extends Model
{
    public const STATUSES = [
        'written_off' => 'Written off', 'repair' => 'At repair', 'to_supplier' => 'To return to supplier',
        'returned_to_supplier' => 'Returned to supplier', 'sold_clearance' => 'Sold as clearance', 'repaired' => 'Repaired — back in stock',
    ];

    public const REASONS = [
        'broken' => 'Broken / torn', 'stain' => 'Stain / colour fault', 'expired' => 'Expired', 'water' => 'Water / moisture',
        'manufacturing' => 'Manufacturing fault', 'lost' => 'Lost / missing', 'customer_return' => 'Damaged customer return', 'other' => 'Other',
    ];

    protected $fillable = [
        'damage_no', 'product_id', 'product_variant_id', 'warehouse_id', 'qty', 'unit_cost', 'source', 'return_item_id', 'reason',
        'note', 'photo', 'status', 'supplier_id', 'recovered', 'resolved_at', 'created_by', 'company_return_id', 'batch_no', 'expiry_date',
    ];

    protected $casts = ['qty' => 'float', 'unit_cost' => 'decimal:2', 'recovered' => 'decimal:2', 'resolved_at' => 'datetime', 'expiry_date' => 'date'];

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

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function value(): float
    {
        return round($this->qty * (float) $this->unit_cost, 2);
    }

    /** নিট ক্ষতি = মূল্য − ফেরত পাওয়া টাকা */
    public function loss(): float
    {
        return round(max(0, $this->value() - (float) $this->recovered), 2);
    }

    public static function nextNumber(): string
    {
        $base = 'DM-'.\App\Sync\Node::tag().now()->format('ym').'-';
        $last = self::where('damage_no', 'like', $base.'%')->orderByRaw('length(damage_no) desc, damage_no desc')->value('damage_no');

        return $base.str_pad((string) ($last ? (int) substr($last, strlen($base)) + 1 : 1), 4, '0', STR_PAD_LEFT);
    }
}
