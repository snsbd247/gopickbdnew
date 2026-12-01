<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ফেজ ৭: Facebook Conversions API-র জন্য ব্রাউজারের _fbp/_fbc কুকি আর পাঠানোর সময় */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('fbp')->nullable()->after('fbclid');
            $table->string('fbc')->nullable()->after('fbp');
            $table->dateTime('capi_sent_at')->nullable()->after('fbc');
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['fbp', 'fbc', 'capi_sent_at']));
    }
};
