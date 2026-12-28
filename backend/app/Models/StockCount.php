<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** স্টক গণনা — গুনে মিলিয়ে দেখা (ফেজ ১১) */
class StockCount extends Model
{
    use \App\Models\Concerns\ScopedByWarehouse;
    public const STATUSES = ['draft' => 'Counting', 'completed' => 'Completed'];

    protected $fillable = ['count_no', 'warehouse_id', 'count_date', 'status', 'note', 'created_by', 'completed_at'];

    protected $casts = ['count_date' => 'date', 'completed_at' => 'datetime'];

    public function items(): HasMany
    {
        return $this->hasMany(StockCountItem::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public static function nextNumber(): string
    {
        $base = 'SC-'.\App\Sync\Node::tag().now()->format('ym').'-';
        $last = self::withoutGlobalScope('branch')->where('count_no', 'like', $base.'%')->orderByRaw('length(count_no) desc, count_no desc')->value('count_no');

        return $base.str_pad((string) ($last ? (int) substr($last, strlen($base)) + 1 : 1), 4, '0', STR_PAD_LEFT);
    }
}
