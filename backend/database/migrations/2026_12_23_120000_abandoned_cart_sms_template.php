<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** v1.39.1: Abandoned carts → Send SMS-এর ডিফল্ট লেখা (Message templates-এ বদলানো যায়)। শুধু ডেটা। */
return new class extends Migration
{
    public function up(): void
    {
        $where = ['key' => 'abandoned_cart', 'channel' => 'sms', 'locale' => 'en'];
        if (! DB::table('message_templates')->where($where)->exists()) {
            DB::table('message_templates')->insert($where + [
                'body' => 'Dear {name}, you did not finish your order for {product}. Order now: {link} -{site}',
                'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('message_templates')->where(['key' => 'abandoned_cart', 'channel' => 'sms'])->delete();
    }
};
