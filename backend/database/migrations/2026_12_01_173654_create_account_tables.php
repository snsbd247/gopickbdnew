<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ফেজ ৪: কাস্টমারের ঠিকানা, OTP, কনফার্মেশন কল লগ, উইশলিস্ট।
     */
    public function up(): void
    {
        Schema::create('addresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('label', 50)->nullable();          // বাসা / অফিস
            $table->string('name', 120);
            $table->string('phone', 15);
            $table->text('address');
            $table->foreignId('delivery_zone_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('otp_codes', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 15)->index();
            $table->enum('purpose', ['register', 'login', 'reset']);
            $table->string('code_hash');
            $table->dateTime('expires_at'); // TIMESTAMP নয়: MariaDB প্রথম TIMESTAMP-এ ON UPDATE বসিয়ে দেয়
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('used_at')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('order_calls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_id')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('result', ['confirmed', 'no_answer', 'busy', 'cancelled', 'wrong_number', 'callback']);
            $table->text('note')->nullable();
            $table->timestamp('callback_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('wishlists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['user_id', 'product_id']);
        });

        Schema::table('reviews', function (Blueprint $table) {
            $table->foreign('customer_id')->references('id')->on('customers')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('reviews', fn (Blueprint $table) => $table->dropForeign(['customer_id']));
        Schema::dropIfExists('wishlists');
        Schema::dropIfExists('order_calls');
        Schema::dropIfExists('otp_codes');
        Schema::dropIfExists('addresses');
    }
};
