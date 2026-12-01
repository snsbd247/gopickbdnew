<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * হোমপেজ কনটেন্ট: ব্যানার (hero স্লাইডার + promo), স্ট্যাটিক পেজ, নিউজলেটার।
     */
    public function up(): void
    {
        Schema::create('banners', function (Blueprint $table) {
            $table->id();
            $table->enum('position', ['hero', 'promo'])->index();
            $table->json('kicker')->nullable();       // (T) ছোট উপরের লাইন: "ঘরের সৌন্দর্য বাড়ুক"
            $table->json('title');                    // (T) বড় হেডলাইন (একাধিক লাইন \n দিয়ে)
            $table->json('subtitle')->nullable();     // (T)
            $table->json('button_text')->nullable();  // (T)
            $table->json('badge_text')->nullable();   // (T) প্রোমোর গোল ব্যাজ: "বিশেষ ছাড় ৩০%"
            $table->string('link')->nullable();
            $table->string('image');
            $table->string('bg_color', 9)->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            $table->json('title');                    // (T)
            $table->string('slug', 191)->unique();
            $table->json('content')->nullable();      // (T)
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('newsletter_subscribers', function (Blueprint $table) {
            $table->id();
            $table->string('email', 191)->unique();
            $table->string('locale', 5)->default('en');
            $table->string('ip', 45)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('newsletter_subscribers');
        Schema::dropIfExists('pages');
        Schema::dropIfExists('banners');
    }
};
