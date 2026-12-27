<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** মেম্বারশিপ (plan.md §১৪.ঠ-১৩; মডিউল membership) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_tiers', function (Blueprint $t) {
            $t->id();
            $t->string('name', 60)->unique();
            $t->decimal('min_spent', 12, 2)->default(0);       // এত টাকার কেনাকাটায় এই ধাপ
            $t->decimal('discount_percent', 5, 2)->default(0);
            $t->timestamps();
        });
        Schema::table('customers', function (Blueprint $t) {
            $t->string('member_no', 20)->nullable()->unique();
            $t->foreignId('member_tier_id')->nullable()->constrained()->nullOnDelete();
            $t->boolean('member_tier_fixed')->default(false); // হাতে বসানো ধাপ: নিজে থেকে বদলায় না
            $t->date('member_since')->nullable();
        });
        Schema::table('orders', fn (Blueprint $t) => $t->decimal('member_discount', 12, 2)->default(0)); // discount-এর ভেতরের অংশ
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn('member_discount'));
        Schema::table('customers', function (Blueprint $t) {
            $t->dropConstrainedForeignId('member_tier_id');
            $t->dropUnique(['member_no']);
            $t->dropColumn(['member_no', 'member_tier_fixed', 'member_since']);
        });
        Schema::dropIfExists('member_tiers');
    }
};
