<?php

namespace Database\Seeders;

use App\Services\Settings\SettingsRepository;
use Illuminate\Database\Seeder;

/** ব্যবসার মূল তথ্য (মালিকের দেয়া)। আগে থেকে মান থাকলে বদলায় না। */
class SettingsSeeder extends Seeder
{
    public function run(SettingsRepository $settings): void
    {
        $defaults = [
            'general.site_name' => 'NokshiRong',
            'general.tagline_en' => 'A touch of tradition, a story of colourful life',
            'general.tagline_bn' => 'ঐতিহ্যের ছোঁয়ায়, রঙিন জীবনের গল্প',
            'general.phone' => '01315556633',
            'general.whatsapp_number' => '8801315556633',
            'general.email' => 'support@nokshirong.com',
            'general.address_en' => 'House#66, UCB Bank Building, Shankar Rd, Dhanmondi, Dhaka',
            'general.address_bn' => 'বাড়ি#৬৬, ইউসিবি ব্যাংক বিল্ডিং, শংকর রোড, ধানমন্ডি, ঢাকা',
            'general.default_locale' => 'en',
        ];

        foreach ($defaults as $key => $value) {
            if ($settings->get($key) === null) {
                $settings->set($key, $value);
            }
        }
    }
}
