<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** SMS ক্যাম্পেইন (plan.md §১৪.ঠ-১১; মডিউল sms_campaigns) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_campaigns', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);
            $t->text('message');
            $t->json('filters')->nullable();
            $t->string('status', 12)->default('draft')->index(); // draft | sending | done | stopped
            $t->timestamp('send_at')->nullable();
            $t->unsignedInteger('people')->default(0);
            $t->unsignedInteger('parts')->default(0); // মোট কয়টা SMS ধরা হয়েছে
            $t->timestamp('finished_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('sms_campaign_people', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sms_campaign_id')->constrained()->cascadeOnDelete();
            $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $t->string('phone', 20);
            $t->string('code', 8)->nullable()->unique(); // "SMS চাই না" লিংক
            $t->string('status', 10)->default('pending'); // pending | queued | sent | failed | skipped
            $t->timestamp('sent_at')->nullable();
            $t->unique(['sms_campaign_id', 'phone']);
            $t->index(['sms_campaign_id', 'status']);
        });
        Schema::create('sms_opt_outs', function (Blueprint $t) {
            $t->id();
            $t->string('phone', 20)->unique();
            $t->string('source', 10)->default('staff'); // staff | link
            $t->string('note', 200)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Permissions::sync();
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_opt_outs');
        Schema::dropIfExists('sms_campaign_people');
        Schema::dropIfExists('sms_campaigns');
    }
};
