<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** AI assistant (মডিউল ai_assistant, v1.48.0, plan.md §১৪.ট-১৪): মাসের সীমা আর খরচের হিসাব। লেখা রাখা হয় না। ONLINE_ONLY। */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('feature', 20);                      // product, reply, ask
            $t->string('model', 60);
            $t->unsignedInteger('input_tokens')->default(0);
            $t->unsignedInteger('output_tokens')->default(0);
            $t->decimal('cost_usd', 10, 6)->default(0);     // আনুমানিক
            $t->string('status', 40);                       // end_turn, tool_use, refusal, ..., failed
            $t->string('error', 120)->nullable();
            $t->timestamps();
            $t->index('created_at');
        });
        Permissions::sync();
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_requests');
    }
};
