<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** গুদাম থেকে গুদামে মাল পাঠানো (ফেজ ১১) */
class StockTransfer extends Model
{
    public const STATUSES = ['draft' => 'Draft', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];

    protected $fillable = ['transfer_no', 'from_warehouse_id', 'to_warehouse_id', 'transfer_date', 'status', 'note', 'created_by', 'completed_at'];

    protected $casts = ['transfer_date' => 'date', 'completed_at' => 'datetime'];

    public function items(): HasMany
    {
        return $this->hasMany(StockTransferItem::class);
    }

    public function from(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'from_warehouse_id');
    }

    public function to(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'to_warehouse_id');
    }

    public static function nextNumber(): string
    {
        $base = 'TR-'.now()->format('ym').'-';
        $last = self::where('transfer_no', 'like', $base.'%')->orderByDesc('transfer_no')->value('transfer_no');

        return $base.str_pad((string) ($last ? (int) substr($last, strlen($base)) + 1 : 1), 4, '0', STR_PAD_LEFT);
    }
}
