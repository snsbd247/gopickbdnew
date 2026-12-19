<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** অর্ডার কনফার্মেশনের অটো কল (plan.md §৯.ক, v1.22.0) — প্রতিটা চেষ্টা এক সারি; শুধু মূল সাইটে (সিংক হয় না) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('auto_calls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('attempt')->default(1);
            $table->string('status', 12)->default('queued'); // queued, calling, done, skipped, failed
            $table->string('outcome', 16)->nullable();        // confirmed, cancel, callback, no_answer, busy, failed
            $table->string('digit', 4)->nullable();
            $table->string('provider', 20)->nullable();
            $table->string('provider_ref', 100)->nullable()->index();
            $table->text('message')->nullable();
            $table->string('note', 255)->nullable();
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('called_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'scheduled_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('auto_calls');
    }
};
