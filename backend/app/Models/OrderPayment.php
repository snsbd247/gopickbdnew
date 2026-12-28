<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** অর্ডারের টাকা পাওয়া (POS: একাধিক পদ্ধতি, পরে বাকি আদায়)। অনলাইনের বিকাশ PGW থাকে `payments`-এ। */
class OrderPayment extends Model
{
    public const METHODS = ['cash' => 'Cash', 'card' => 'Card', 'bkash' => 'bKash', 'nagad' => 'Nagad', 'bank' => 'Bank transfer', 'cheque' => 'Cheque', 'wallet' => 'Wallet'];

    protected $fillable = ['order_id', 'pos_session_id', 'method', 'amount', 'tendered', 'reference', 'is_due_collection', 'received_by', 'receipt_no', 'note'];

    protected $casts = ['amount' => 'decimal:2', 'tendered' => 'decimal:2', 'is_due_collection' => 'boolean'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    protected static function booted(): void
    {
        // ক্যাশ নেয়ার সময় ওই স্টাফের শিফট খোলা থাকলে টাকাটা তার ড্রয়ারে (Due book, Sales, Repairs... POS-এর বাইরে নিলেও)
        static::creating(function (self $p) {
            if ($p->method === 'cash' && ! $p->pos_session_id && ($u = auth()->user()) instanceof User) {
                $p->pos_session_id = PosSession::withoutGlobalScopes()->where('user_id', $u->id)->whereNull('closed_at')->latest('id')->value('id');
            }
        });
    }

    /** মানি রিসিটের নম্বর (v1.36.0): এক রসিদে কয়েকটা বিলের টাকা থাকতে পারে — MR-{শাখা}{yymm}-0001 */
    public static function nextReceiptNo(): string
    {
        $prefix = 'MR-'.\App\Sync\Node::tag().now()->format('ym').'-';
        $last = static::where('receipt_no', 'like', $prefix.'%')->orderByRaw('length(receipt_no) desc, receipt_no desc')->value('receipt_no');

        return $prefix.str_pad((string) ($last ? (int) substr($last, strlen($prefix)) + 1 : 1), 4, '0', STR_PAD_LEFT);
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(PosSession::class, 'pos_session_id');
    }

    public function change(): float
    {
        return $this->tendered !== null ? max(0, round((float) $this->tendered - (float) $this->amount, 2)) : 0.0;
    }
}
