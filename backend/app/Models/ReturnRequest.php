<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** রিটার্ন (ফেজ ১২): কাস্টমারের অনুরোধ বা কুরিয়ার থেকে ফেরত (RTO) */
class ReturnRequest extends Model
{
    public const STATUSES = [
        'requested' => 'Requested', 'approved' => 'Approved — waiting for parcel', 'rejected' => 'Rejected',
        'received' => 'Received — check items', 'completed' => 'Completed', 'cancelled' => 'Cancelled',
    ];

    /** যেগুলোর কাজ এখনো বাকি */
    public const OPEN = ['requested', 'approved', 'received'];

    public const REASONS = [
        'damaged' => 'Arrived damaged', 'wrong_item' => 'Wrong item / size / colour', 'not_as_described' => 'Not as described',
        'quality' => 'Quality problem', 'changed_mind' => 'Changed mind', 'refused' => 'Refused at delivery', 'not_reachable' => 'Customer not reachable',
        'other' => 'Other',
    ];

    public const REFUND_METHODS = ['none' => 'No refund', 'cash' => 'Cash', 'bkash' => 'bKash', 'bank' => 'Bank', 'wallet' => 'Store credit (wallet)', 'exchange' => 'Exchange (new order)'];

    protected $fillable = [
        'return_no', 'order_id', 'customer_id', 'type', 'status', 'reason', 'reason_note', 'photos', 'requested_via', 'warehouse_id',
        'refund_method', 'refund_amount', 'refund_account_id', 'refund_reference', 'pos_session_id', 'exchange_order_id', 'revenue_recognized', 'admin_note',
        'approved_by', 'approved_at', 'received_by', 'received_at', 'completed_at',
    ];

    protected $casts = [
        'photos' => 'array', 'refund_amount' => 'decimal:2', 'revenue_recognized' => 'boolean',
        'approved_at' => 'datetime', 'received_at' => 'datetime', 'completed_at' => 'datetime',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(ReturnItem::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['requested', 'approved', 'received'], true);
    }

    public function itemsValue(): float
    {
        return round((float) $this->items->sum(fn ($i) => $i->qty * (float) $i->unit_price), 2);
    }

    /** ফেরত মালের দাম, বিলের ছাড় আর আলাদা VAT ভাগ করে (Order::returnCreditSql-এর একই নিয়ম) */
    public function creditValue(): float
    {
        $o = $this->order;
        $ratio = $o && (float) $o->subtotal > 0 ? ((float) $o->total - (float) $o->delivery_charge) / (float) $o->subtotal : 1.0;

        return round($this->itemsValue() * max(0, $ratio), 2);
    }

    public static function nextNumber(): string
    {
        $base = 'RT-'.\App\Sync\Node::tag().now()->format('ym').'-';
        $last = self::where('return_no', 'like', $base.'%')->orderByRaw('length(return_no) desc, return_no desc')->value('return_no');

        return $base.str_pad((string) ($last ? (int) substr($last, strlen($base)) + 1 : 1), 4, '0', STR_PAD_LEFT);
    }
}
