<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ডেলিভারির পর ফিডব্যাক (মডিউল feedback, plan.md §১৪.ট-৫) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_feedback', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->unique()->constrained()->cascadeOnDelete(); // প্রতি অর্ডারে একবার
            $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $t->string('phone', 15)->index();
            $t->string('token', 20)->unique(); // /r/{token}
            $t->unsignedTinyInteger('rating')->nullable()->index(); // NULL = এখনো উত্তর দেয়নি
            $t->text('comment')->nullable();
            $t->timestamp('sent_at')->nullable()->index();
            $t->timestamp('answered_at')->nullable();
            $t->foreignId('ticket_id')->nullable()->constrained()->nullOnDelete(); // খারাপ রেটিং → Helpdesk
            $t->timestamps();
        });
        Permissions::sync();
    }

    public function down(): void
    {
        Schema::dropIfExists('order_feedback');
    }
};
