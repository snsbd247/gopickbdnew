<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Production / BOM (মডিউল production, v1.29.0 — plan.md §১৪.জ-৭) */
return new class extends Migration
{
    public function up(): void
    {
        // পণ্যের রেসিপি: ১টা বানাতে কোন কাঁচামাল কতটুকু
        Schema::create('bom_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->foreignId('material_id')->constrained('products')->cascadeOnDelete();
            $t->foreignId('material_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $t->decimal('qty', 12, 3);
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('production_runs', function (Blueprint $t) {
            $t->id();
            $t->string('no', 20)->unique();                                           // PR-1001
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();
            $t->decimal('qty', 12, 3);
            $t->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $t->decimal('material_cost', 12, 2)->default(0);
            $t->decimal('labour_cost', 12, 2)->default(0);                            // কারিগরের মজুরি
            $t->decimal('other_cost', 12, 2)->default(0);
            $t->decimal('total_cost', 12, 2)->default(0);
            $t->decimal('unit_cost', 12, 2)->default(0);
            $t->string('paid_from', 20)->nullable();                                  // cash / bkash / nagad / bank / unpaid
            $t->string('worker', 120)->nullable();
            $t->string('note', 255)->nullable();
            $t->date('made_on')->index();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('production_run_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('production_run_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name', 255);
            $t->decimal('qty', 12, 3);
            $t->decimal('unit_cost', 12, 2)->default(0);
            $t->decimal('line_cost', 12, 2)->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_run_items');
        Schema::dropIfExists('production_runs');
        Schema::dropIfExists('bom_items');
    }
};
