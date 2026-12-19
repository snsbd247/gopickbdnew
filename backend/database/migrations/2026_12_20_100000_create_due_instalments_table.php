<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Due book (মডিউল due_book, v1.23.0): বাকি বিলের কিস্তি। কতটা শোধ হলো তা বিলের পেমেন্ট থেকে হিসাব হয়
 * (base_paid = কিস্তি করার সময় যতটা শোধ ছিল) — আদায়ে এই টেবিল বদলায় না। শাখার PC-তে সিংক হয় (বিলের শাখা)।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('due_instalments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('seq');
            $table->date('due_date')->index();
            $table->decimal('amount', 12, 2);
            $table->decimal('base_paid', 12, 2)->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['order_id', 'seq']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('due_instalments');
    }
};
