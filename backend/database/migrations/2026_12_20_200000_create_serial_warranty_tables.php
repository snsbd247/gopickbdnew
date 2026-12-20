<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * সিরিয়াল নম্বর আর ওয়ারেন্টি (মডিউল serials, ফেজ ১১ — v1.33.0)।
 * - প্রোডাক্টে: Track serial numbers, ওয়ারেন্টি (মাস + ধরন), সাপ্লায়ারের ওয়ারেন্টি।
 * - product_serials: প্রতিটা পিস আলাদা (স্টকে → বিক্রি → ফেরত/ক্লেইম...), serial_events = তার ইতিহাস।
 * - warranty_claims: কাস্টমারের ওয়ারেন্টি ক্লেইম (মেরামত / বদল / সাপ্লায়ারের কাছে)।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $t) {
            $t->boolean('track_serial')->default(false)->after('track_batches');
            $t->unsignedSmallInteger('warranty_months')->nullable()->after('track_serial');
            $t->string('warranty_type', 20)->nullable()->after('warranty_months'); // shop | brand
            $t->unsignedSmallInteger('supplier_warranty_months')->nullable()->after('warranty_type');
        });

        Schema::table('purchase_items', function (Blueprint $t) {
            $t->text('serials')->nullable()->after('expiry_date'); // প্রতি লাইনে একটা (স্ক্যান/পেস্ট)
            $t->boolean('auto_serial')->default(false)->after('serials'); // সিস্টেম নম্বর বানাবে
        });

        Schema::table('stock_transfer_items', function (Blueprint $t) {
            $t->text('serials')->nullable();
        });

        Schema::create('product_serials', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();
            $t->string('serial', 100);
            $t->foreignId('warehouse_id')->nullable()->constrained()->nullOnDelete();
            $t->string('status', 20)->default('in_stock')->index();
            $t->foreignId('purchase_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $t->decimal('unit_cost', 12, 2)->nullable();
            $t->date('supplier_warranty_until')->nullable();
            $t->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('order_item_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('sold_at')->nullable();
            $t->unsignedSmallInteger('warranty_months')->nullable(); // বিক্রির সময়ের মান
            $t->date('warranty_starts')->nullable(); // POS = বিক্রির দিন, অনলাইন = ডেলিভারির দিন
            $t->date('warranty_until')->nullable()->index();
            $t->boolean('generated')->default(false); // দোকানের বানানো নম্বর (স্টিকার)
            $t->string('note', 255)->nullable();
            $t->timestamps();
            $t->unique(['product_id', 'serial']);
            $t->index('serial');
            $t->index(['product_id', 'product_variant_id', 'status']);
        });

        Schema::create('serial_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_serial_id')->constrained()->cascadeOnDelete();
            $t->string('event', 30);
            $t->string('note', 255)->nullable();
            $t->string('reference_type')->nullable();
            $t->unsignedBigInteger('reference_id')->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('warranty_claims', function (Blueprint $t) {
            $t->id();
            $t->string('claim_no', 30)->unique();
            $t->foreignId('product_serial_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('order_item_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name', 150);
            $t->string('phone', 20);
            $t->text('problem');
            $t->json('photos')->nullable();
            $t->string('status', 20)->default('received')->index();
            $t->boolean('in_warranty')->default(true);
            $t->string('resolution', 20)->nullable(); // repaired | replaced | rejected
            $t->foreignId('replacement_serial_id')->nullable()->constrained('product_serials')->nullOnDelete();
            $t->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('sent_to_supplier_at')->nullable();
            $t->timestamp('back_from_supplier_at')->nullable();
            $t->decimal('charge', 12, 2)->default(0); // ওয়ারেন্টির বাইরে মেরামতের চার্জ
            $t->boolean('charge_paid')->default(false);
            $t->string('charge_method', 20)->nullable();
            $t->timestamp('ready_at')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->text('staff_note')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warranty_claims');
        Schema::dropIfExists('serial_events');
        Schema::dropIfExists('product_serials');
        Schema::table('stock_transfer_items', fn (Blueprint $t) => $t->dropColumn('serials'));
        Schema::table('purchase_items', fn (Blueprint $t) => $t->dropColumn(['serials', 'auto_serial']));
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn(['track_serial', 'warranty_months', 'warranty_type', 'supplier_warranty_months']));
    }
};
