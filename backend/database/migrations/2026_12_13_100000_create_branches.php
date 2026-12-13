<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Multi-branch মডিউল (v1.19.0, plan.md §১৪.ছ)।
 * - শাখা = এক বা একাধিক গুদাম + স্টাফ + নিজের অর্ডার/POS/খরচ/হিসাব/কর্মী।
 * - এখনকার সব কিছু "Head office" (HO) শাখায় বসে — মডিউল বন্ধ থাকলেও (পরে চালু করলে কিছু হারায় না)।
 * - অনলাইনের অর্ডার ডিফল্ট গুদাম (is_default = "Online গুদাম") থেকে যায়, যেটা HO-র।
 */
return new class extends Migration
{
    /** শাখা ট্যাগ পাবে এমন টেবিল */
    private const TAGGED = ['orders', 'pos_terminals', 'pos_sessions', 'expenses', 'journal_entries', 'employees', 'purchases'];

    public function up(): void
    {
        Schema::create('branches', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);
            $t->string('code', 8)->unique();          // অর্ডার/রসিদ নম্বরে বসে: SP-MRP-261213-5
            $t->string('address')->nullable();
            $t->string('phone', 30)->nullable();
            $t->string('invoice_note')->nullable();   // শাখার রসিদ/ইনভয়েসে দোকানের ঠিকানার জায়গায়
            $t->boolean('is_head_office')->default(false);
            $t->boolean('is_active')->default(true);
            $t->foreignId('cash_account_id')->nullable()->constrained('accounts')->nullOnDelete(); // শাখার নিজের ক্যাশ (HO = মূল Cash)
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('branch_user', function (Blueprint $t) {
            $t->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->primary(['branch_id', 'user_id']);
        });

        Schema::table('warehouses', function (Blueprint $t) {
            $t->foreignId('branch_id')->nullable()->after('id')->constrained()->restrictOnDelete();
        });
        foreach (self::TAGGED as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->foreignId('branch_id')->nullable()->after('id')->constrained()->restrictOnDelete();
            });
        }

        // শাখা থেকে শাখায় ট্রান্সফার দুই ধাপে: Send (পথে) → Receive
        DB::statement("ALTER TABLE stock_transfers MODIFY status ENUM('draft','in_transit','completed','cancelled') NOT NULL DEFAULT 'draft'");
        Schema::table('stock_transfers', function (Blueprint $t) {
            $t->dateTime('sent_at')->nullable()->after('completed_at');
            $t->foreignId('received_by')->nullable()->after('sent_at')->constrained('users')->nullOnDelete();
        });

        // এখনকার সব কিছু → Head office
        $now = now();
        $ho = DB::table('branches')->insertGetId([
            'name' => 'Head office', 'code' => 'HO', 'is_head_office' => true, 'is_active' => true, 'sort' => 0,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('warehouses')->update(['branch_id' => $ho]);
        foreach (self::TAGGED as $table) {
            DB::table($table)->update(['branch_id' => $ho]);
        }
        $admins = DB::table('users')->where('type', 'admin')->pluck('id');
        DB::table('branch_user')->insert($admins->map(fn ($id) => ['branch_id' => $ho, 'user_id' => $id])->all());

        // নতুন পার্মিশন: Branches, See all branches (ম্যানেজার আর শেয়ারহোল্ডার ডিফল্টে সব শাখা দেখে)
        \App\Support\Permissions::sync();
    }

    public function down(): void
    {
        foreach (array_merge(self::TAGGED, ['warehouses']) as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropConstrainedForeignId('branch_id'));
        }
        Schema::table('stock_transfers', function (Blueprint $t) {
            $t->dropConstrainedForeignId('received_by');
            $t->dropColumn('sent_at');
        });
        DB::table('stock_transfers')->where('status', 'in_transit')->update(['status' => 'draft']);
        DB::statement("ALTER TABLE stock_transfers MODIFY status ENUM('draft','completed','cancelled') NOT NULL DEFAULT 'draft'");
        Schema::dropIfExists('branch_user');
        Schema::dropIfExists('branches');
    }
};
