<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * মালিকের অনুরোধ (2026-12-02): অর্ডার সোর্স `admin`, Purchase & Suppliers, Expenses, Visitors।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE orders MODIFY source ENUM('website','landing_page','whatsapp','facebook','phone','admin') NOT NULL");
        }

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('contact_person', 120)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('email', 191)->nullable();
            $table->text('address')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->string('purchase_no', 30)->unique();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->date('purchase_date');
            $table->enum('status', ['draft', 'ordered', 'received', 'cancelled'])->default('draft')->index();
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('other_cost', 10, 2)->default(0);   // ভাড়া, লেবার ইত্যাদি
            $table->decimal('total', 12, 2)->default(0);
            $table->decimal('paid', 12, 2)->default(0);
            $table->text('note')->nullable();
            $table->dateTime('received_at')->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('purchase_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');
            $table->unsignedInteger('qty');
            $table->decimal('unit_cost', 10, 2);
            $table->decimal('line_total', 12, 2);
        });

        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expense_category_id')->constrained()->restrictOnDelete();
            $table->date('expense_date')->index();
            $table->decimal('amount', 12, 2);
            $table->enum('method', ['cash', 'bkash', 'bank', 'card', 'other'])->default('cash');
            $table->string('reference', 100)->nullable();
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // ভিজিটর: প্রতি পেজ ভিউ একটা লাইন (IP রাখা হয় না — ব্রাউজারের র‍্যান্ডম ID-র হ্যাশ)
        Schema::create('page_views', function (Blueprint $table) {
            $table->id();
            $table->char('visitor_id', 40)->index();
            $table->char('session_id', 40)->index();
            $table->string('path', 255);
            $table->string('page_type', 20)->index();
            $table->string('referrer_host', 120)->nullable();
            $table->string('source', 40)->index();
            $table->string('utm_campaign', 100)->nullable();
            $table->enum('device', ['mobile', 'tablet', 'desktop'])->default('mobile');
            $table->string('locale', 5)->nullable();
            $table->dateTime('created_at')->index();
        });

        // শুরুর খরচের ক্যাটাগরি (অ্যাডমিন থেকে বদলানো যায়)
        $now = now();
        foreach (['Facebook Ads', 'Packaging', 'Courier & Delivery', 'Salary', 'Rent', 'Utility Bills', 'Product Photography', 'Others'] as $name) {
            DB::table('expense_categories')->insert(['name' => $name, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('page_views');
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('expense_categories');
        Schema::dropIfExists('purchase_items');
        Schema::dropIfExists('purchases');
        Schema::dropIfExists('suppliers');
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE orders MODIFY source ENUM('website','landing_page','whatsapp','facebook','phone') NOT NULL");
        }
    }
};
