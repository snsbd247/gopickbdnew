<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** মালিকের নির্দেশ (2026-12-02): কোন IP কোন পেজ, কোন সোর্স থেকে — ভিজিটর লগ (১৮০ দিন রাখা হয়) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('page_views', function (Blueprint $table) {
            $table->string('ip', 45)->nullable()->after('session_id')->index();
            $table->string('referrer', 255)->nullable()->after('referrer_host');
            $table->string('browser', 40)->nullable()->after('device');
            $table->string('os', 40)->nullable()->after('browser');
        });
    }

    public function down(): void
    {
        Schema::table('page_views', fn (Blueprint $table) => $table->dropColumn(['ip', 'referrer', 'browser', 'os']));
    }
};
