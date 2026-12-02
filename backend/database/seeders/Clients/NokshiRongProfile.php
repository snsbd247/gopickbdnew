<?php

namespace Database\Seeders\Clients;

use App\Services\Settings\SettingsRepository;
use App\Support\Brand;
use Illuminate\Database\Seeder;

/**
 * ক্লায়েন্ট প্রোফাইল: NokshiRong (প্রথম ক্লায়েন্ট)। ফেজ ৯ — White-label।
 * শুধু এই ক্লায়েন্টের ইনস্টলে চালাতে হয়:
 *   php artisan db:seed --class="Database\Seeders\Clients\NokshiRongProfile" --force
 * আগে থেকে মান থাকলে বদলায় না (অ্যাডমিনে বদলানো তথ্য নষ্ট হয় না)।
 * লোগোর ফাইল `public/images/`-এ আছে (logo-wordmark.png, logo-round.png)।
 */
class NokshiRongProfile extends Seeder
{
    public const VALUES = [
        'general.site_name' => 'NokshiRong',
        'general.tagline_en' => 'A touch of tradition, a story of colourful life',
        'general.tagline_bn' => 'ঐতিহ্যের ছোঁয়ায়, রঙিন জীবনের গল্প',
        'general.phone' => '01315556633',
        'general.whatsapp_number' => '8801315556633',
        'general.email' => 'support@nokshirong.com',
        'general.address_en' => 'House#66, UCB Bank Building, Shankar Rd, Dhanmondi, Dhaka',
        'general.address_bn' => 'বাড়ি#৬৬, ইউসিবি ব্যাংক বিল্ডিং, শংকর রোড, ধানমন্ডি, ঢাকা',
        'general.about_en' => 'Combining local heritage and modern style — clothing, home textiles and care products. NokshiRong, your trusted online shop.',
        'general.about_bn' => 'দেশীয় ঐতিহ্য ও আধুনিকতার সমন্বয়ে পোশাক, ঘরের টেক্সটাইল ও যত্নের পণ্য নিয়ে নকশীরঙ — আপনার ভরসার অনলাইন শপ।',
        'general.default_locale' => 'en',
        Brand::LOGO => '/images/logo-wordmark.png',
        Brand::LOGO_ROUND => '/images/logo-round.png',
        Brand::FAVICON => '/favicon.png',
    ];

    public function run(SettingsRepository $settings): void
    {
        foreach (self::VALUES as $key => $value) {
            if ($settings->get($key) === null) {
                $settings->set($key, $value);
            }
        }
    }
}
