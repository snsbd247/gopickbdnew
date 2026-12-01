<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ফেজ ৩: ল্যান্ডিং পেজ (প্রোডাক্ট ডিটেইল পেজ থেকে সম্পূর্ণ আলাদা), ভিজিট গণনা, ইনকমপ্লিট অর্ডার।
     */
    public function up(): void
    {
        Schema::create('landing_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('title');                          // অ্যাডমিনের জন্য নাম
            $table->string('slug', 191)->unique();            // /lp/{slug}
            $table->enum('locale', ['en', 'bn'])->default('bn');
            $table->json('sections')->nullable();             // Filament Builder: [{type, data}]
            $table->json('theme')->nullable();                // {primary, accent}
            $table->json('packages')->nullable();             // [{label, note, qty, price, free_delivery}]
            $table->decimal('offer_price', 10, 2)->nullable(); // প্যাকেজ না থাকলে প্রতি পিসের অফার দাম
            $table->boolean('free_delivery')->default(false);
            $table->boolean('require_advance')->default(false);
            $table->timestamp('countdown_ends_at')->nullable();
            $table->string('pixel_id', 32)->nullable();
            $table->string('seo_title')->nullable();
            $table->string('seo_description', 500)->nullable();
            $table->string('og_image')->nullable();
            $table->enum('status', ['draft', 'published'])->default('draft')->index();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('landing_page_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('landing_page_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->unsignedInteger('visits')->default(0);
            $table->unique(['landing_page_id', 'date']);
        });

        Schema::create('incomplete_orders', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 15)->index();
            $table->string('name', 120)->nullable();
            $table->text('address')->nullable();
            $table->json('cart')->nullable();                 // [{product_id, variant_id, qty, name}]
            $table->enum('source', ['website', 'landing_page'])->default('website');
            $table->foreignId('landing_page_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ip', 45)->nullable();
            $table->foreignId('converted_order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->foreignId('contacted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('status', ['new', 'contacted', 'converted', 'ignored'])->default('new')->index();
            $table->text('note')->nullable();
            $table->timestamps();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreign('landing_page_id')->references('id')->on('landing_pages')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropForeign(['landing_page_id']));
        Schema::dropIfExists('incomplete_orders');
        Schema::dropIfExists('landing_page_visits');
        Schema::dropIfExists('landing_pages');
    }
};
