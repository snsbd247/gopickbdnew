<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * মেসেজ টেমপ্লেট — অ্যাডমিন থেকে এডিট করা যায়।
 * ভেরিয়েবল: {name} {order_no} {total} {track_url} {courier} {tracking_code} {site}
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

    public const VARIABLES = ['name', 'order_no', 'total', 'track_url', 'courier', 'tracking_code', 'site'];

    protected $fillable = ['key', 'channel', 'locale', 'whatsapp_template_name', 'body', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public static function render(string $body, array $vars): string
    {
        return strtr($body, collect($vars)->mapWithKeys(fn ($v, $k) => ['{'.$k.'}' => (string) $v])->all());
    }
}
