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
                'bn' => '{name}, আপনার অর্ডার {order_no} গ্রহণ করা হয়েছে। মোট ৳{total}। ট্র্যাক: {track_url} -{site}',
                'en' => 'Dear {name}, your order {order_no} is received. Total Tk {total}. Track: {track_url} -{site}',
            ],
            'order_confirmed' => [
                'bn' => 'আপনার অর্ডার {order_no} কনফার্ম হয়েছে। শীঘ্রই পাঠানো হবে। -{site}',
                'en' => 'Your order {order_no} is confirmed and will be shipped soon. -{site}',
            ],
            'order_shipped' => [
                'bn' => 'অর্ডার {order_no} {courier} কুরিয়ারে দেয়া হয়েছে। ট্র্যাকিং: {tracking_code}। {track_url}',
                'en' => 'Order {order_no} handed to {courier}. Tracking: {tracking_code}. {track_url}',
            ],
            'order_delivered' => [
                'bn' => 'অর্ডার {order_no} ডেলিভারি হয়েছে। {site} থেকে কেনাকাটার জন্য ধন্যবাদ!',
                'en' => 'Order {order_no} delivered. Thank you for shopping with {site}!',
            ],
            'order_cancelled' => [
                'bn' => 'আপনার অর্ডার {order_no} বাতিল করা হয়েছে। প্রশ্ন থাকলে কল করুন। -{site}',
                'en' => 'Your order {order_no} has been cancelled. Call us for any query. -{site}',
            ],
        ];

        // OTP — শুধু SMS
        foreach (['bn' => '{site} ভেরিফিকেশন কোড: {code} ({minutes} মিনিট মেয়াদ)। কাউকে জানাবেন না।', 'en' => '{site} verification code: {code} (valid for {minutes} minutes). Do not share it with anyone.'] as $locale => $body) {
            MessageTemplate::firstOrCreate(['key' => 'otp', 'channel' => 'sms', 'locale' => $locale], ['body' => $body, 'is_active' => true]);
        }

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
