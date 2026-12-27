<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** কোন নড়াচড়ায় কোন ব্যাচ থেকে কত গেল/ফিরল (plan.md §১৪.ঠ-৩) — আগে শুধু বিক্রিতে ব্যাচ কমত */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('batch_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_batch_id')->constrained()->cascadeOnDelete();
            $t->foreignId('stock_movement_id')->nullable()->index(); // NULL = হাতে সংশোধন (মোট স্টক বদলায় না)
            $t->decimal('qty', 12, 3);                               // + ফিরল, − গেল
            $t->string('note', 255)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('batch_movements');
    }
};
