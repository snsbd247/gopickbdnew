<?php

namespace Database\Seeders;

use App\Models\MessageTemplate;
use Illuminate\Database\Seeder;

/**
 * ডিফল্ট মেসেজ টেমপ্লেট (বাংলা SMS ছোট রাখা — Unicode-এ প্রতি SMS ৭০ অক্ষর)।
 * আগে থেকে থাকলে বদলায় না (মালিক অ্যাডমিন থেকে এডিট করে থাকতে পারেন)।
 */
class MessageTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $sms = [
            'order_placed' => [
                'en' => 'Dear {name}, your order {order_no} is received. Total Tk {total}. Track: {track_url} -{site}',
            ],
            'order_confirmed' => [
                'en' => 'Your order {order_no} is confirmed and will be shipped soon. -{site}',
            ],
            'order_shipped' => [
                'en' => 'Order {order_no} handed to {courier}. Tracking: {tracking_code}. {track_url}',
            ],
            'order_delivered' => [
                'en' => 'Order {order_no} delivered. Thank you for shopping with {site}!',
            ],
            'order_cancelled' => [
                'en' => 'Your order {order_no} has been cancelled. Call us for any query. -{site}',
            ],
        ];

        // OTP — শুধু SMS
        foreach (['en' => '{site} verification code: {code} (valid for {minutes} minutes). Do not share it with anyone.'] as $locale => $body) {
            MessageTemplate::firstOrCreate(['key' => 'otp', 'channel' => 'sms', 'locale' => $locale], ['body' => $body, 'is_active' => true]);
        }

        // Abandoned carts → Send SMS (স্টাফ নিজে পাঠায়, শুধু SMS) — v1.39.1
        MessageTemplate::firstOrCreate(['key' => 'abandoned_cart', 'channel' => 'sms', 'locale' => 'en'], ['body' => MessageTemplate::ABANDONED_CART_DEFAULT, 'is_active' => true]);

        foreach ($sms as $key => $byLocale) {
            foreach ($byLocale as $locale => $body) {
                MessageTemplate::firstOrCreate(['key' => $key, 'channel' => 'sms', 'locale' => $locale], ['body' => $body, 'is_active' => true]);
                // WhatsApp: Meta-তে একই নামে টেমপ্লেট অনুমোদন করাতে হবে; body = প্যারামিটারের ক্রম
                MessageTemplate::firstOrCreate(
                    ['key' => $key, 'channel' => 'whatsapp', 'locale' => $locale],
                    ['whatsapp_template_name' => $key, 'body' => $key === 'order_shipped' ? 'name,order_no,courier,tracking_code,track_url' : 'name,order_no,total,track_url', 'is_active' => true],
                );
            }
        }
    }
}
