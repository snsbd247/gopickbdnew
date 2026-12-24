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

    /** এই ফোনে Abandoned carts থেকে পাঠানো SMS-এর লগ (মালিক 2026-12-24: কাকে মেসেজ গেছে বোঝা) */
    public const SMS_SENT = ['sent', 'delivered', 'read'];

    private static function smsLogs(): \Illuminate\Database\Query\Builder
    {
        return \Illuminate\Support\Facades\DB::table('notification_logs as nl')->where('nl.template_key', 'abandoned_cart')->where('nl.channel', 'sms')
            ->whereColumn('nl.phone', 'incomplete_orders.phone');
    }

    /**
     * SMS-এর হিসাব ফোন ধরে (একই কাস্টমার আবার চেকআউটে এলে নতুন কার্ট হয় — আগের SMS সেখানেও দেখায়):
     * sms_sent (কয়বার গেছে), sms_failed, sms_last_at, sms_last_error
     */
    public function scopeWithSmsInfo(\Illuminate\Database\Eloquent\Builder $q): \Illuminate\Database\Eloquent\Builder
    {
        if (empty($q->getQuery()->columns)) {
            $q->select('incomplete_orders.*');
        }

        return $q->addSelect([
            'sms_sent' => self::smsLogs()->whereIn('nl.status', self::SMS_SENT)->selectRaw('count(*)'),
            'sms_failed' => self::smsLogs()->where('nl.status', 'failed')->selectRaw('count(*)'),
            'sms_last_at' => self::smsLogs()->selectRaw('max(nl.created_at)'),
            'sms_last_error' => self::smsLogs()->where('nl.status', 'failed')->orderByDesc('nl.id')->limit(1)->select('nl.error'),
        ]);
    }

    /** ফিল্টার: none = এখনো পাঠানো হয়নি, sent = গেছে, failed = চেষ্টা হয়েছে কিন্তু একটাও যায়নি */
    public function scopeSmsState(\Illuminate\Database\Eloquent\Builder $q, string $state): \Illuminate\Database\Eloquent\Builder
    {
        return match ($state) {
            'sent' => $q->whereExists(self::smsLogs()->whereIn('nl.status', self::SMS_SENT)->selectRaw('1')),
            'failed' => $q->whereExists(self::smsLogs()->where('nl.status', 'failed')->selectRaw('1'))
                ->whereNotExists(self::smsLogs()->whereIn('nl.status', self::SMS_SENT)->selectRaw('1')),
            'none' => $q->whereNotExists(self::smsLogs()->whereIn('nl.status', [...self::SMS_SENT, 'failed', 'queued'])->selectRaw('1')),
            default => $q,
        };
    }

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
     * পণ্যের জায়গায় "your items"। লিংক ছোট: প্রোডাক্ট /p/{id}, ল্যান্ডিং পেজ /l/{id}।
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
            'link' => $this->source === 'landing_page' && $this->landing_page_id
                ? url('/l/'.$this->landing_page_id)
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
