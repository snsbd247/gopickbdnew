<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** গুদাম থেকে গুদামে মাল পাঠানো (ফেজ ১১) */
class StockTransfer extends Model
{
    use \App\Models\Concerns\ScopedByWarehouse;

    /** শাখার স্টাফ পাঠানো আর আসা দুই ট্রান্সফারই দেখে */
    protected static array $branchWarehouseColumns = ['from_warehouse_id', 'to_warehouse_id'];
    public const STATUSES = ['draft' => 'Draft', 'in_transit' => 'In transit', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];

    protected $fillable = ['transfer_no', 'from_warehouse_id', 'to_warehouse_id', 'transfer_date', 'status', 'note', 'created_by', 'completed_at', 'sent_at', 'received_by'];

    protected $casts = ['transfer_date' => 'date', 'completed_at' => 'datetime', 'sent_at' => 'datetime'];

    /** Multi-branch: দুই শাখার মধ্যে হলে দুই ধাপ — পাঠানো শাখা Send, পাওয়া শাখা Receive */
    public function betweenBranches(): bool
    {
        if (! \App\Support\Branches::enabled()) {
            return false;
        }
        $b = Warehouse::withoutGlobalScope('branch')->whereIn('id', [$this->from_warehouse_id, $this->to_warehouse_id])->pluck('branch_id', 'id');

        return ($b[$this->from_warehouse_id] ?? null) !== ($b[$this->to_warehouse_id] ?? null);
    }

    /**
     * অফলাইন সিংক: যে শাখার নিজের কম্পিউটার আছে, তার গুদামের পাঠানো/পাওয়া শুধু সেই কম্পিউটারে —
     * নইলে মূল সাইট আর শাখা দুই জায়গায় একই মাল দুবার ঢোকে।
     */
    public function assertHere(int $warehouseId): void
    {
        $branch = \App\Sync\Tables::warehouseBranch($warehouseId);
        if (\App\Sync\Node::isLocal() ? $branch !== \App\Sync\Node::branchId() : isset(\App\Sync\Capture::deviceBranches()[$branch])) {
            throw new \RuntimeException('This branch works on its own computer (offline sync). Do this step there; it reaches here automatically.');
        }
    }

    /** পথে থাকা মাল ফেরত নেয়া: অন্য শাখার কম্পিউটার এর মধ্যে মাল বুঝে নিয়ে থাকতে পারে, তাই সেখানে নয় */
    public function assertCanCallBack(): void
    {
        $here = \App\Sync\Node::isLocal() ? [] : \App\Sync\Capture::deviceBranches();
        $other = array_filter([$this->from_warehouse_id, $this->to_warehouse_id], fn ($w) => \App\Sync\Node::isLocal()
            ? \App\Sync\Tables::warehouseBranch((int) $w) !== \App\Sync\Node::branchId()
            : isset($here[\App\Sync\Tables::warehouseBranch((int) $w)]));
        if ($other) {
            throw new \RuntimeException('The goods are already on the way to a branch with its own computer. Let that branch receive them and send them back.');
        }
    }

    /** স্টাফ এই গুদামের শাখায় কাজ করেন কিনা (সব শাখা দেখার অনুমতি থাকলে হ্যাঁ) */
    public static function canActAt(int $warehouseId): bool
    {
        $ids = \App\Support\Branches::allowedIds(auth()->user());

        return $ids === null || in_array((int) Warehouse::withoutGlobalScope('branch')->whereKey($warehouseId)->value('branch_id'), $ids, true);
    }

    public function items(): HasMany
    {
        return $this->hasMany(StockTransferItem::class);
    }

    public function from(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'from_warehouse_id')->withoutGlobalScope('branch');
    }

    public function to(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'to_warehouse_id')->withoutGlobalScope('branch'); // অন্য শাখার গুদামও দেখায়
    }

    public static function nextNumber(): string
    {
        $base = 'TR-'.\App\Sync\Node::tag().now()->format('ym').'-';
        $last = self::withoutGlobalScope('branch')->where('transfer_no', 'like', $base.'%')->orderByRaw('length(transfer_no) desc, transfer_no desc')->value('transfer_no');

        return $base.str_pad((string) ($last ? (int) substr($last, strlen($base)) + 1 : 1), 4, '0', STR_PAD_LEFT);
    }
}
