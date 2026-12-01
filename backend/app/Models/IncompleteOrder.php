<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ফর্মে নম্বর লিখে অর্ডার না করে চলে গেছে — স্টাফ ফোন করে অর্ডার নিতে পারবে */
class IncompleteOrder extends Model
{
    public const NEW = 'new';
    public const CONTACTED = 'contacted';
    public const CONVERTED = 'converted';
    public const IGNORED = 'ignored';

    protected $fillable = [
        'phone', 'name', 'address', 'cart', 'source', 'landing_page_id', 'ip',
        'converted_order_id', 'contacted_by', 'status', 'note',
    ];

    protected $attributes = ['status' => self::NEW, 'source' => 'website'];

    protected $casts = ['cart' => 'array'];

    public function landingPage(): BelongsTo
    {
        return $this->belongsTo(LandingPage::class)->withTrashed();
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'converted_order_id');
    }

    /** অর্ডার হয়ে গেলে একই নম্বরের খোলা ইনকমপ্লিট রেকর্ডগুলো "converted" */
    public static function markConverted(Order $order): void
    {
        static::where('phone', $order->phone)
            ->whereIn('status', [self::NEW, self::CONTACTED])
            ->where('created_at', '>=', now()->subDays(7))
            ->update(['status' => self::CONVERTED, 'converted_order_id' => $order->id]);
    }
}
