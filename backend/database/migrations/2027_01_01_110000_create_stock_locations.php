<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** পণ্যের জায়গা: গুদাম → রুম → র‍্যাক → তাক (মডিউল locations, plan.md §১৪.ঠ-৪) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_locations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('warehouse_id')->constrained()->cascadeOnDelete();
            $t->string('room', 40)->nullable();
            $t->string('rack', 40);
            $t->string('shelf', 40)->nullable();
            $t->string('code', 60);          // R1-A-03 — তাকের গায়ে লেখা থাকে
            $t->string('note', 160)->nullable();
            $t->unsignedInteger('sort')->default(0); // মাল তোলার ক্রম
            $t->timestamps();
            $t->unique(['warehouse_id', 'code']);
        });

        Schema::create('product_locations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('stock_location_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_variant_id')->nullable()->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('vkey')->default(0); // ভ্যারিয়েন্ট id বা 0 — unique-এর জন্য
            $t->boolean('is_main')->default(true);      // মূল তাক; বাকিগুলো বাড়তি
            $t->timestamps();
            $t->unique(['stock_location_id', 'product_id', 'vkey']);
            $t->index(['product_id', 'vkey']);
        });

        \App\Support\Permissions::sync();
    }

    public function down(): void
    {
        Schema::dropIfExists('product_locations');
        Schema::dropIfExists('stock_locations');
    }
};
