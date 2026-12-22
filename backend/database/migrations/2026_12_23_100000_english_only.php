<?php

use App\Services\Settings\SettingsRepository;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * v1.39.0 — পুরো সফটওয়্যার শুধু English (মালিকের সিদ্ধান্ত, 2026-12-22)।
 * - বাংলা মেসেজ টেমপ্লেট মোছা (English টেমপ্লেট থাকে, কাস্টমার এখন সেগুলোই পায়)
 * - অটো কল আর বাকির রিমাইন্ডারের লেখায় বাংলা থাকলে সেটিং মুছে English ডিফল্টে ফেরা
 * - ল্যান্ডিং পেজ আর ডিফল্ট ভাষা = en
 * দোকানের নিজের ডেটা (পণ্যের নাম, কাস্টমার) বদলানো হয় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('message_templates')) {
            DB::table('message_templates')->where('locale', 'bn')->delete();
        }
        if (Schema::hasTable('landing_pages')) {
            DB::table('landing_pages')->where('locale', '!=', 'en')->update(['locale' => 'en']);
        }

        $s = app(SettingsRepository::class);
        foreach (['autocall.message', 'due.reminder_message'] as $key) {
            if (preg_match('/[\x{0980}-\x{09F2}\x{09F4}-\x{09FF}]/u', (string) $s->get($key))) { // ৳ বাদে
                $s->set($key, null);
            }
        }
        if ($s->get('general.default_locale') === 'bn') {
            $s->set('general.default_locale', 'en');
        }
    }

    public function down(): void
    {
        // বাংলা টেমপ্লেট ফেরত আনা হয় না
    }
};
