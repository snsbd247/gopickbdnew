<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * POS মডিউল (মালিকের অনুরোধ 2026-12-03, plan.md §১৪.খ — ফেজ ১১-এর সম্প্রসারণ)।
 * POS বিক্রি একই `orders` টেবিলে (`source = pos`); পেমেন্ট `order_payments`-এ (একাধিক পদ্ধতি, বাকি আদায়)।
 */
return new class extends Migration
{
    public function up(): void
    {
        $mysql = DB::getDriverName() === 'mysql';
        if ($mysql) {
            DB::statement("ALTER TABLE orders MODIFY source ENUM('website','landing_page','whatsapp','facebook','phone','admin','pos') NOT NULL");
            DB::statement("ALTER TABLE orders MODIFY payment_method ENUM('cod','bkash','pos') NOT NULL DEFAULT 'cod'");
            DB::statement("ALTER TABLE orders MODIFY area_type ENUM('inside_dhaka','outside_dhaka','sub_dhaka') NULL");
        }

        Schema::create('pos_terminals', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80);
            $t->foreignId('warehouse_id')->constrained()->restrictOnDelete(); // কোন দোকানের স্টক থেকে বিক্রি
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('pos_sessions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pos_terminal_id')->constrained()->restrictOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();      // ক্যাশিয়ার
            $t->timestamp('opened_at');
            $t->decimal('opening_cash', 12, 2)->default(0);
            $t->timestamp('closed_at')->nullable();
            $t->decimal('expected_cash', 12, 2)->nullable();
            $t->decimal('closing_cash', 12, 2)->nullable();                     // গোনা ক্যাশ
            $t->decimal('difference', 12, 2)->nullable();                       // গোনা − প্রত্যাশিত
            $t->string('note', 255)->nullable();
            $t->timestamps();
            $t->index(['pos_terminal_id', 'closed_at']);
        });

        Schema::create('pos_cash_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pos_session_id')->constrained()->cascadeOnDelete();
            $t->enum('type', ['in', 'out']);
            $t->decimal('amount', 12, 2);
            $t->string('reason', 191);
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('pos_holds', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pos_terminal_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('label', 120);
            $t->json('cart');
            $t->timestamps();
        });

        Schema::table('orders', function (Blueprint $t) {
            $t->foreignId('pos_session_id')->nullable()->after('landing_page_id')->constrained()->nullOnDelete();
            $t->foreignId('warehouse_id')->nullable()->after('pos_session_id')->constrained()->nullOnDelete(); // স্টক এই গুদাম থেকে
        });

        Schema::create('order_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('pos_session_id')->nullable()->constrained()->nullOnDelete();
            $t->string('method', 20);                 // cash, card, bkash, nagad, bank, wallet
            $t->decimal('amount', 12, 2);
            $t->decimal('tendered', 12, 2)->nullable(); // ক্যাশ: কাস্টমার কত দিল (ফেরত = tendered − amount)
            $t->string('reference', 100)->nullable();   // TrxID / কার্ডের শেষ ৪ অঙ্ক
            $t->boolean('is_due_collection')->default(false);
            $t->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['pos_session_id', 'method']);
        });

        \Spatie\Permission\Models\Role::findOrCreate('cashier', 'web');
    }

    public function down(): void
    {
        Schema::dropIfExists('order_payments');
        Schema::table('orders', function (Blueprint $t) {
            $t->dropConstrainedForeignId('warehouse_id');
            $t->dropConstrainedForeignId('pos_session_id');
        });
        Schema::dropIfExists('pos_holds');
        Schema::dropIfExists('pos_cash_movements');
        Schema::dropIfExists('pos_sessions');
        Schema::dropIfExists('pos_terminals');
        if (DB::getDriverName() === 'mysql') {
            // POS অর্ডার থাকলে enum ছোট করা যায় না — "admin" সোর্সে নিয়ে যাওয়া
            DB::table('orders')->where('source', 'pos')->update(['source' => 'admin']);
            DB::table('orders')->where('payment_method', 'pos')->update(['payment_method' => 'cod']);
            DB::table('orders')->whereNull('area_type')->update(['area_type' => 'inside_dhaka']);
            DB::statement("ALTER TABLE orders MODIFY source ENUM('website','landing_page','whatsapp','facebook','phone','admin') NOT NULL");
            DB::statement("ALTER TABLE orders MODIFY payment_method ENUM('cod','bkash') NOT NULL DEFAULT 'cod'");
            DB::statement("ALTER TABLE orders MODIFY area_type ENUM('inside_dhaka','outside_dhaka','sub_dhaka') NOT NULL");
        }
    }
};
