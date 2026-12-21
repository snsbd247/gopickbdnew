<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** সিরিয়ালের ইতিহাস: কবে কেনা, বিক্রি, ফেরত, ক্লেইম... (মডিউল serials) */
class SerialEvent extends Model
{
    public const EVENTS = [
        'received' => 'Received (purchase)', 'added' => 'Added by hand', 'sold' => 'Sold', 'released' => 'Back in stock (order cancelled / edited)',
        'returned' => 'Returned by customer', 'warranty_start' => 'Warranty started', 'transfer_out' => 'Sent to another warehouse',
        'transfer_in' => 'Received in warehouse', 'claim' => 'Warranty claim', 'claim_status' => 'Claim update', 'replaced' => 'Replaced',
        'replacement' => 'Given as replacement', 'to_supplier' => 'Sent to supplier', 'from_supplier' => 'Back from supplier',
        'damaged' => 'Marked damaged', 'lost' => 'Marked lost', 'found' => 'Found / back in stock', 'count' => 'Stock check', 'supplier_return' => 'Returned to supplier (purchase return)',
    ];

    protected $fillable = ['product_serial_id', 'event', 'note', 'reference_type', 'reference_id', 'user_id'];

    public function serial(): BelongsTo
    {
        return $this->belongsTo(ProductSerial::class, 'product_serial_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
