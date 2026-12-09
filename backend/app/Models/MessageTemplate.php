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

    public static function label(?string $key): ?string
    {
        return self::EVENTS[$key] ?? self::SYSTEM[$key] ?? $key;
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
