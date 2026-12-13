<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * অফলাইন সিংক (plan.md §১৪.ছ ধাপ ২-৩)। সিংক চালু না করলে এই টেবিলগুলো খালি থাকে, কিছুই বদলায় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        // প্রতিটা নোডের পরিবর্তনের নোট (outbox) — ক্লাউডে: শাখার PC-গুলো এখান থেকে টানে
        Schema::create('sync_changes', function (Blueprint $t) {
            $t->id();
            $t->string('tbl', 64);
            $t->unsignedBigInteger('row_id');
            $t->char('op', 1); // u = আছে/বদলেছে, d = মুছেছে, m = কাস্টমার মার্জ
            $t->unsignedBigInteger('branch_id')->nullable();
            $t->unsignedBigInteger('branch2_id')->nullable();
            $t->unsignedBigInteger('origin_device_id')->nullable(); // কোন PC থেকে এসেছে (তাকে আর ফেরত নয়)
            $t->timestamp('created_at')->nullable()->index();
            $t->index(['tbl', 'row_id']);
        });

        // ক্লাউডে: শাখার কম্পিউটার (প্রতি শাখায় একটা)
        Schema::create('sync_devices', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80);
            $t->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $t->unsignedTinyInteger('slot')->unique(); // ID-র ভাগ (২..৯৯)
            $t->string('token_hash', 64)->nullable();
            $t->string('pair_code_hash', 64)->nullable();
            $t->timestamp('pair_expires_at')->nullable();
            $t->timestamp('paired_at')->nullable();
            $t->timestamp('last_seen_at')->nullable();
            $t->unsignedBigInteger('last_push_seq')->default(0);
            $t->unsignedInteger('pending')->default(0); // PC-তে পাঠানোর বাকি (শেষ রিপোর্ট)
            $t->string('app_version', 20)->nullable();
            $t->string('last_ip', 45)->nullable();
            $t->boolean('is_active')->default(true);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        // একই ফোনের দুই কাস্টমার এক হলে: পুরনো id → আসল id
        Schema::create('sync_aliases', function (Blueprint $t) {
            $t->id();
            $t->string('tbl', 64);
            $t->unsignedBigInteger('from_id');
            $t->unsignedBigInteger('to_id');
            $t->timestamp('created_at')->nullable();
            $t->unique(['tbl', 'from_id']);
        });

        // যা মেলানো যায়নি — অ্যাডমিন দেখে ঠিক করবে
        Schema::create('sync_issues', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('device_id')->nullable();
            $t->string('tbl', 64)->nullable();
            $t->unsignedBigInteger('row_id')->nullable();
            $t->string('kind', 30);
            $t->string('message', 500);
            $t->longText('payload')->nullable();
            $t->timestamp('resolved_at')->nullable();
            $t->timestamps();
        });

        // শাখার PC-র নিজের অবস্থা (cursor ইত্যাদি) — key/value
        Schema::create('sync_state', function (Blueprint $t) {
            $t->string('key', 64)->primary();
            $t->longText('value')->nullable();
            $t->timestamp('updated_at')->nullable();
        });

        // স্টক লেজারের লাইন মোট স্টক বদলেছিল কিনা (ট্রান্সফারে বদলায় না) — অন্য নোডে একই হিসাব করতে
        Schema::table('stock_movements', function (Blueprint $t) {
            $t->boolean('affects_total')->default(true)->after('qty');
        });
        \Illuminate\Support\Facades\DB::table('stock_movements')->whereIn('type', ['transfer_in', 'transfer_out'])->update(['affects_total' => false]);
    }

    public function down(): void
    {
        Schema::table('stock_movements', fn (Blueprint $t) => $t->dropColumn('affects_total'));
        Schema::dropIfExists('sync_state');
        Schema::dropIfExists('sync_issues');
        Schema::dropIfExists('sync_aliases');
        Schema::dropIfExists('sync_devices');
        Schema::dropIfExists('sync_changes');
    }
};
