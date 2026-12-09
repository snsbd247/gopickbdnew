<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** কাস্টমার নিজে অর্ডার বাতিল করলে তার রেকর্ড + পরে যোগাযোগের (কল/SMS/WhatsApp) লগ */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_cancellations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // অ্যাকাউন্ট থেকে হলে
            $table->string('channel', 10);                 // guest | account
            $table->string('reason', 30);                  // OrderCancellation::REASONS
            $table->text('note')->nullable();              // কাস্টমারের লেখা
            $table->string('ip', 45)->nullable();
            $table->string('follow_up', 15)->default('new'); // new | contacted | recovered | closed
            $table->json('contacts')->nullable();          // [{at, by, method, note}]
            $table->timestamp('last_contacted_at')->nullable();
            $table->timestamps();
            $table->index(['follow_up', 'created_at']);
            $table->index('created_at');
        });
        // নতুন মেন্যুর পার্মিশন (Customer cancellations) ডিফল্ট রোলগুলোকে
        \App\Support\Permissions::sync();
    }

    public function down(): void
    {
        Schema::dropIfExists('order_cancellations');
    }
};
