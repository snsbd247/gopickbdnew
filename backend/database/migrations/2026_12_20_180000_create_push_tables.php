<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Customer app (PWA) — push notifications (মডিউল customer_app, v1.31.0 — plan.md §১৪.জ-৯) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_subscriptions', function (Blueprint $t) {
            $t->id();
            $t->text('endpoint');                                   // ব্রাউজারের push সার্ভিসের ঠিকানা (গোপন রাখার মতো)
            $t->char('endpoint_hash', 64)->unique();                // sha256 — service worker এটা দিয়ে বার্তা আনে
            $t->string('p256dh', 120)->nullable();
            $t->string('auth', 40)->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $t->string('locale', 5)->nullable();
            $t->string('user_agent', 255)->nullable();
            $t->unsignedTinyInteger('failures')->default(0);
            $t->timestamp('last_push_at')->nullable();
            $t->timestamps();
        });

        Schema::create('push_campaigns', function (Blueprint $t) {
            $t->id();
            $t->string('title', 80);
            $t->string('body', 200);
            $t->string('url', 255)->nullable();
            $t->unsignedInteger('sent')->default(0);
            $t->unsignedInteger('opened')->default(0);              // service worker বার্তা আনল (= দেখানো হলো)
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('push_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('push_subscription_id')->constrained()->cascadeOnDelete();
            $t->foreignId('push_campaign_id')->nullable()->constrained()->nullOnDelete();
            $t->string('title', 120);
            $t->string('body', 255);
            $t->string('url', 255)->nullable();
            $t->timestamp('delivered_at')->nullable();
            $t->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_messages');
        Schema::dropIfExists('push_campaigns');
        Schema::dropIfExists('push_subscriptions');
    }
};
