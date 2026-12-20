<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Helpdesk (মডিউল helpdesk, v1.26.0, plan.md §১৪.জ-৪): কাস্টমারের অভিযোগ/প্রশ্ন টিকিট, কথোপকথন, স্টাফ, সময়ের হিসাব।
 * শুধু মূল সাইটে (সিংক ONLINE_ONLY)।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tickets', function (Blueprint $t) {
            $t->id();
            $t->string('no', 20)->unique();                        // TK-1001
            $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // কাস্টমারের অ্যাকাউন্ট
            $t->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name', 120);
            $t->string('phone', 15)->index();
            $t->string('subject', 160);
            $t->string('category', 20);                             // order, delivery, product, return, payment, other
            $t->string('priority', 10)->default('normal');          // low, normal, high
            $t->string('status', 10)->default('open')->index();     // open, pending, solved, closed
            $t->string('source', 10)->default('website');           // website, phone, admin
            $t->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('first_response_at')->nullable();
            $t->timestamp('solved_at')->nullable();
            $t->timestamp('last_message_at')->nullable()->index();
            $t->timestamps();
        });

        Schema::create('ticket_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $t->string('author', 10);                               // customer, staff, note (ভেতরের নোট — কাস্টমার দেখে না), system
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->text('body');
            $t->boolean('sms_sent')->default(false);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_messages');
        Schema::dropIfExists('tickets');
    }
};
