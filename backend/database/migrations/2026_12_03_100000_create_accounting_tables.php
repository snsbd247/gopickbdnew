<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ফেজ ১০ — Accounting (ডাবল-এন্ট্রি)।
 * accounts (Chart of Accounts) · journal_entries · journal_lines · supplier_payments
 * আর অর্ডারে VAT ও আইটেমে কেনা দামের স্ন্যাপশট (COGS-এর জন্য)।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 120);
            $table->enum('type', ['asset', 'liability', 'equity', 'income', 'expense'])->index();
            $table->foreignId('parent_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->boolean('is_group')->default(false);      // গ্রুপে সরাসরি এন্ট্রি হয় না
            $table->boolean('is_cash_bank')->default(false);  // ক্যাশ/বিকাশ/ব্যাংক — Cash book, Payment/Receipt ভাউচার
            $table->string('system_key', 60)->nullable()->unique(); // অটো-এন্ট্রির জন্য (cash, sales, cogs, expcat:5 …)
            $table->boolean('is_active')->default(true);
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->string('entry_no', 30)->unique();
            $table->date('entry_date')->index();
            $table->enum('type', ['journal', 'payment', 'receipt', 'contra', 'auto', 'opening', 'closing'])->index();
            $table->nullableMorphs('source');                 // কোথা থেকে (Order, Payment, Shipment, Purchase …)
            $table->string('source_event', 40)->nullable();   // order.delivered, cod.settled …
            $table->string('narration', 500)->nullable();
            $table->decimal('total', 14, 2)->default(0);
            $table->foreignId('reversal_of_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->boolean('is_reversed')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            // একই ঘটনায় দুবার এন্ট্রি নয় (রিভার্সাল আলাদা event নামে)
            $table->unique(['source_type', 'source_id', 'source_event'], 'journal_source_unique');
        });

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_entry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->decimal('debit', 14, 2)->default(0);
            $table->decimal('credit', 14, 2)->default(0);
            $table->string('memo', 255)->nullable();
            $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->index(['account_id', 'journal_entry_id']);
        });

        Schema::create('supplier_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_id')->nullable()->constrained()->nullOnDelete();
            $table->date('paid_on');
            $table->decimal('amount', 12, 2);
            $table->foreignId('account_id')->nullable()->constrained('accounts')->nullOnDelete(); // কোথা থেকে দেয়া
            $table->string('reference', 100)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->foreignId('account_id')->nullable()->after('method')->constrained('accounts')->nullOnDelete(); // কোথা থেকে দেয়া
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->decimal('unit_cost', 10, 2)->nullable()->after('unit_price'); // অর্ডারের সময়ের কেনা দাম (COGS)
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('vat_amount', 12, 2)->default(0)->after('discount');
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn('vat_amount'));
        Schema::table('order_items', fn (Blueprint $t) => $t->dropColumn('unit_cost'));
        Schema::table('expenses', function (Blueprint $t) {
            $t->dropConstrainedForeignId('account_id');
        });
        Schema::dropIfExists('supplier_payments');
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journal_entries');
        Schema::dropIfExists('accounts');
    }
};
