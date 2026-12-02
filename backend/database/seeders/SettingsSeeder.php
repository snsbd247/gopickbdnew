<?php

namespace Database\Seeders;

use App\Services\Settings\SettingsRepository;
use Illuminate\Database\Seeder;

/**
 * নতুন ইনস্টলের সাধারণ ডিফল্ট (ফেজ ৯ — White-label: কোনো দোকানের নিজস্ব তথ্য এখানে নয়)।
 * দোকানের আসল তথ্য আসে ইনস্টলার (`app:install`) বা ক্লায়েন্ট প্রোফাইল (`Database\Seeders\Clients\*`) থেকে।
 * আগে থেকে মান থাকলে বদলায় না।
 */
class SettingsSeeder extends Seeder
{
    public function run(SettingsRepository $settings): void
    {
        $defaults = [
            'general.site_name' => config('app.name') ?: 'My Shop',
            'general.default_locale' => 'en',
        ];

        foreach ($defaults as $key => $value) {
            if ($settings->get($key) === null) {
                $settings->set($key, $value);
            }
        }
    }
}
