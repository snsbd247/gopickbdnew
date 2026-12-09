<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** OTP SMS-এর লেখা অ্যাডমিন থেকে এডিট করার জন্য Message templates-এ `otp` (শুধু SMS, en/bn) */
return new class extends Migration
{
    public function up(): void
    {
        $bodies = [
            'bn' => '{site} ভেরিফিকেশন কোড: {code} ({minutes} মিনিট মেয়াদ)। কাউকে জানাবেন না।',
            'en' => '{site} verification code: {code} (valid for {minutes} minutes). Do not share it with anyone.',
        ];
        foreach ($bodies as $locale => $body) {
            $where = ['key' => 'otp', 'channel' => 'sms', 'locale' => $locale];
            if (! DB::table('message_templates')->where($where)->exists()) {
                DB::table('message_templates')->insert($where + ['body' => $body, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        DB::table('message_templates')->where('key', 'otp')->delete();
    }
};
