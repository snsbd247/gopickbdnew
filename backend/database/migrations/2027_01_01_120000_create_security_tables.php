<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** নিরাপত্তা (plan.md §১৪.ঠ-১): দুই ধাপের লগইন + কাজের হিসাব; বাইরের ব্যাকআপ (§১৪.ঠ-২)। শাখার PC-তে সিংক হয় না। */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('two_factor_secrets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->text('secret');                 // encrypted
            $t->text('recovery')->nullable();   // encrypted, কোডগুলোর hash
            $t->unsignedBigInteger('last_step')->default(0); // একই কোড দুবার নয়
            $t->timestamp('confirmed_at')->nullable();
            $t->timestamps();
        });

        Schema::create('activity_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->nullable()->index(); // স্টাফ মুছলেও হিসাব থাকে, তাই FK নেই
            $t->string('user_name', 120)->nullable();
            $t->string('action', 20);           // created | updated | deleted | restored | login | security
            $t->string('area', 40)->index();
            $t->string('subject_type', 60)->nullable();
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->string('subject', 190)->nullable();
            $t->json('changes')->nullable();    // {ঘর: [আগে, পরে]}
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->nullable()->index();
            $t->index(['subject_type', 'subject_id']);
        });

        Schema::create('backup_uploads', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 10);             // db | uploads
            $t->string('file', 190)->unique();  // storage/app/backups-এর ফাইল
            $t->unsignedBigInteger('size')->default(0);
            $t->unsignedBigInteger('sent')->default(0);
            $t->string('status', 12)->default('pending'); // pending | sending | done | failed
            $t->text('session_url')->nullable(); // encrypted — Google-এর resumable লিংক
            $t->string('drive_id', 120)->nullable();
            $t->unsignedSmallInteger('tries')->default(0);
            $t->string('error', 300)->nullable();
            $t->timestamp('done_at')->nullable();
            $t->timestamps();
        });
        \App\Support\Permissions::sync();
    }

    public function down(): void
    {
        Schema::dropIfExists('backup_uploads');
        Schema::dropIfExists('activity_logs');
        Schema::dropIfExists('two_factor_secrets');
    }
};
