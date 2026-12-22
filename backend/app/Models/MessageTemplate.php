<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * মেসেজ টেমপ্লেট — অ্যাডমিন থেকে এডিট করা যায়।
 * ভেরিয়েবল: {name} {order_no} {total} {track_url} {courier} {tracking_code} {site}; OTP: {code} {minutes} {site}
 * WhatsApp: whatsapp_template_name = Meta-তে অনুমোদিত টেমপ্লেট, body = প্যারামিটারের ক্রম (কমা দিয়ে)।
 */
class MessageTemplate extends Model
{
    public const EVENTS = [
        'order_placed' => 'Order placed',
        'order_confirmed' => 'Order confirmed',
        'order_shipped' => 'Handed to courier',
        'order_delivered' => 'Delivered',
        'order_cancelled' => 'Cancelled',
    ];

    /** শুধু SMS, সবসময় যায় (notify টগল নেই, WhatsApp নেই) */
    public const SYSTEM = ['otp' => 'OTP code (login / password reset)'];

    /** শুধু SMS, স্টাফ নিজে পাঠায় (Abandoned carts → Send SMS) — v1.39.1 */
    public const STAFF = ['abandoned_cart' => 'Abandoned cart reminder (sent by staff)'];

    public const CART_VARIABLES = ['name', 'product', 'link', 'site'];

    /** টেমপ্লেট না থাকলে এটা (ইংরেজি, সাধারণত ১টা SMS) */
    public const ABANDONED_CART_DEFAULT = 'Dear {name}, you did not finish your order for {product}. Order now: {link} -{site}';

    public static function label(?string $key): ?string
    {
        return self::EVENTS[$key] ?? self::SYSTEM[$key] ?? self::STAFF[$key] ?? $key;
    }

    /** অ্যাডমিনে সেভ করা লেখা, না থাকলে ডিফল্ট */
    public static function abandonedCartText(): string
    {
        return (string) (static::where(['key' => 'abandoned_cart', 'channel' => 'sms', 'locale' => 'en'])->value('body') ?: self::ABANDONED_CART_DEFAULT);
    }

    /** ইভেন্ট অনুযায়ী ভেরিয়েবল — OTP-তে অর্ডারের তথ্য নেই */
    public const OTP_VARIABLES = ['code', 'minutes', 'site'];

    public const VARIABLES = ['name', 'order_no', 'total', 'track_url', 'courier', 'tracking_code', 'site'];

    protected $fillable = ['key', 'channel', 'locale', 'whatsapp_template_name', 'body', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public static function render(string $body, array $vars): string
    {
        return strtr($body, collect($vars)->mapWithKeys(fn ($v, $k) => ['{'.$k.'}' => (string) $v])->all());
    }
}
