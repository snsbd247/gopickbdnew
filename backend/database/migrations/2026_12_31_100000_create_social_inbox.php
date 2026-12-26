<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Social inbox (মডিউল social_inbox, v1.48.0, plan.md §১৪.ট-১৩)। শুধু মূল সাইটে (সিংক ONLINE_ONLY)। */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_conversations', function (Blueprint $t) {
            $t->id();
            $t->string('channel', 12);                              // messenger, instagram, whatsapp
            $t->string('contact_id', 64);                           // PSID / IGSID / WhatsApp নম্বর (বা user id)
            $t->string('alt_id', 64)->nullable()->index();          // WhatsApp-এর business-scoped user id
            $t->string('name', 120)->nullable();
            $t->string('phone', 15)->nullable()->index();
            $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $t->string('status', 10)->default('open');              // open, done
            $t->unsignedInteger('unread')->default(0);
            $t->string('last_message', 160)->nullable();
            $t->timestamp('last_message_at')->nullable();
            $t->timestamp('last_inbound_at')->nullable();           // ২৪ ঘণ্টার নিয়মের জন্য
            $t->timestamps();
            $t->unique(['channel', 'contact_id']);
            $t->index(['status', 'last_message_at']);
        });
        Schema::create('social_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('conversation_id')->constrained('social_conversations')->cascadeOnDelete();
            $t->string('direction', 8);                             // in, out, note, system
            $t->string('external_id', 255)->nullable()->unique();   // Meta-র মেসেজ id — দুবার এলে বাদ
            $t->text('body')->nullable();
            $t->json('attachments')->nullable();
            $t->string('status', 12)->default('received');          // received, queued, sending, sent, delivered, read, failed, note
            $t->string('error', 255)->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('sent_at')->nullable();
            $t->timestamps();
            $t->index(['conversation_id', 'sent_at']);
        });
        Schema::create('canned_replies', function (Blueprint $t) {
            $t->id();
            $t->string('title', 60);
            $t->text('body');
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamps();
        });
        Permissions::sync();
    }

    public function down(): void
    {
        Schema::dropIfExists('canned_replies');
        Schema::dropIfExists('social_messages');
        Schema::dropIfExists('social_conversations');
    }
};
