<?php

namespace App\Models;

use App\Services\Sms\SmsManager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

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

    /**
     * SMS-এর ভেরিয়েবল {name} {product} {link} {site} (v1.39.1)। সব ইংরেজি অক্ষরে রাখা হয় —
     * বাংলা/বিশেষ অক্ষর থাকলে SMS ইউনিকোড হয়ে যায় (৭০ অক্ষরে ১টা, খরচ দ্বিগুণ): তখন নামের জায়গায় "Customer",
     * পণ্যের জায়গায় "your items"। লিংক ছোট: /p/{id} বা ল্যান্ডিং পেজ /lp/{slug}।
     */
    public function smsVars(): array
    {
        $first = collect($this->cart ?? [])->first() ?? [];
        $product = ! empty($first['product_id']) ? Product::find($first['product_id']) : null;
        $item = SmsManager::plain((string) ($product?->name ?: ($first['name'] ?? '')));
        $item = $item !== '' && SmsManager::isPlain($item) ? Str::limit($item, 40, '...') : 'your items';
        $more = max(0, count($this->cart ?? []) - 1);
        $name = SmsManager::plain((string) $this->name);
        $site = SmsManager::plain(\App\Support\Brand::name());

        return [
            'name' => $name !== '' && SmsManager::isPlain($name) ? Str::limit($name, 20, '') : 'Customer',
            'product' => $item.($more ? ' +'.$more.' more' : ''),
            'link' => $this->source === 'landing_page' && $this->landingPage?->slug
                ? url('/lp/'.$this->landingPage->slug)
                : (! empty($first['product_id']) ? url('/p/'.$first['product_id']) : url('/')),
            'site' => SmsManager::isPlain($site) ? $site : '',
        ];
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
