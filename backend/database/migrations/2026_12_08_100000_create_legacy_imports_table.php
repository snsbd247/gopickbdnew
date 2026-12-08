<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * পুরনো সিস্টেম থেকে ডেটা আনার মানচিত্র (import:legacy-shop)।
 * পুরনো id (UUID) → নতুন id, যাতে কমান্ড বারবার চালালেও একই জিনিস দুবার না ঢোকে।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legacy_imports', function (Blueprint $table) {
            $table->id();
            $table->string('source', 40);      // পুরনো টেবিলের নাম, যেমন products
            $table->string('legacy_id', 64);   // পুরনো id
            $table->unsignedBigInteger('target_id');
            $table->timestamps();
            $table->unique(['source', 'legacy_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legacy_imports');
    }
};
