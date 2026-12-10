<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** মেন্যুর লাল ব্যাজ = অ্যাডমিন এখনো দেখেনি এমন বাতিল (Cancellations পেজ খুললে seen_at বসে) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_cancellations', function (Blueprint $t) {
            $t->timestamp('seen_at')->nullable()->after('last_contacted_at')->index();
        });
    }

    public function down(): void
    {
        Schema::table('order_cancellations', function (Blueprint $t) {
            $t->dropColumn('seen_at');
        });
    }
};
