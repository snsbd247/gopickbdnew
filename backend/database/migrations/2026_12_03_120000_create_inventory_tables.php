<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ফেজ ১১ — Inventory: একাধিক গুদাম, স্টক লেজার, ট্রান্সফার, স্টক গণনা, ব্যাচ/মেয়াদ, reorder level।
 * products.stock / product_variants.stock আগের মতো "সব গুদামের মোট" থাকে (স্টোরফ্রন্ট বদলায় না);
 * গুদাম-অনুযায়ী ভাগ warehouse_stocks-এ। এখনকার স্টক "Main warehouse"-এ বসে।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('code', 20)->unique();
            $table->string('address')->nullable();
            $table->string('phone', 30)->nullable();
            $table->boolean('is_default')->default(false);   // অনলাইনের অর্ডার আগে এখান থেকে যায়
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('warehouse_stocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warehouse_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('vkey')->default(0); // ভ্যারিয়েন্ট id বা 0 — unique-এর জন্য (NULL unique হয় না)
            $table->integer('qty')->default(0);
            $table->timestamps();
            $table->unique(['warehouse_id', 'product_id', 'vkey']);
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->integer('qty');                // + এলো, − গেল
            $table->integer('stock_after');        // এই গুদামে পরের পরিমাণ
            $table->string('type', 30)->index();   // opening, purchase, sale, sale_cancel, transfer_in/out, adjustment, count, manual, return, damage
            $table->nullableMorphs('reference');
            $table->decimal('unit_cost', 10, 2)->nullable();
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent()->index();
        });

        Schema::create('stock_transfers', function (Blueprint $table) {
            $table->id();
            $table->string('transfer_no', 30)->unique();
            $table->foreignId('from_warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('to_warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->date('transfer_date');
            $table->enum('status', ['draft', 'completed', 'cancelled'])->default('draft')->index();
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_transfer_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_transfer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('qty');
        });

        Schema::create('stock_counts', function (Blueprint $table) {
            $table->id();
            $table->string('count_no', 30)->unique();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->date('count_date');
            $table->enum('status', ['draft', 'completed'])->default('draft')->index();
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_count_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_count_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();
            $table->integer('system_qty');
            $table->integer('counted_qty')->nullable();
        });

        Schema::create('product_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->string('batch_no', 60);
            $table->date('expiry_date')->nullable()->index();
            $table->unsignedInteger('qty_received');
            $table->integer('qty_left');
            $table->decimal('unit_cost', 10, 2)->nullable();
            $table->foreignId('purchase_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->unsignedInteger('reorder_level')->nullable()->after('stock'); // NULL = সাধারণ সীমা (৫)
            $table->boolean('track_batches')->default(false)->after('reorder_level');
        });
        Schema::table('purchases', function (Blueprint $table) {
            $table->foreignId('warehouse_id')->nullable()->after('supplier_id')->constrained()->nullOnDelete();
        });
        Schema::table('purchase_items', function (Blueprint $table) {
            $table->string('batch_no', 60)->nullable()->after('line_total');
            $table->date('expiry_date')->nullable()->after('batch_no');
        });

        // এখনকার স্টক → Main warehouse (+ opening লেজার লাইন)
        $now = now();
        $wh = DB::table('warehouses')->insertGetId(['name' => 'Main warehouse', 'code' => 'MAIN', 'is_default' => true, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        $rows = DB::table('products')->where('has_variants', false)->whereNull('deleted_at')->get(['id', 'stock', 'cost_price'])
            ->map(fn ($p) => ['product_id' => $p->id, 'variant' => null, 'qty' => (int) $p->stock, 'cost' => $p->cost_price])
            ->merge(DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.has_variants', true)->whereNull('p.deleted_at')
                ->get(['v.id', 'v.product_id', 'v.stock', 'p.cost_price'])
                ->map(fn ($v) => ['product_id' => $v->product_id, 'variant' => $v->id, 'qty' => (int) $v->stock, 'cost' => $v->cost_price]));
        foreach ($rows->chunk(500) as $chunk) {
            DB::table('warehouse_stocks')->insert($chunk->map(fn ($r) => [
                'warehouse_id' => $wh, 'product_id' => $r['product_id'], 'product_variant_id' => $r['variant'], 'vkey' => $r['variant'] ?? 0,
                'qty' => $r['qty'], 'created_at' => $now, 'updated_at' => $now,
            ])->values()->all());
            DB::table('stock_movements')->insert($chunk->filter(fn ($r) => $r['qty'] != 0)->map(fn ($r) => [
                'product_id' => $r['product_id'], 'product_variant_id' => $r['variant'], 'warehouse_id' => $wh, 'qty' => $r['qty'],
                'stock_after' => $r['qty'], 'type' => 'opening', 'unit_cost' => $r['cost'], 'note' => 'Stock when inventory started', 'created_at' => $now,
            ])->values()->all());
        }
    }

    public function down(): void
    {
        Schema::table('purchase_items', fn (Blueprint $t) => $t->dropColumn(['batch_no', 'expiry_date']));
        Schema::table('purchases', fn (Blueprint $t) => $t->dropConstrainedForeignId('warehouse_id'));
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn(['reorder_level', 'track_batches']));
        foreach (['product_batches', 'stock_count_items', 'stock_counts', 'stock_transfer_items', 'stock_transfers', 'stock_movements', 'warehouse_stocks', 'warehouses'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
