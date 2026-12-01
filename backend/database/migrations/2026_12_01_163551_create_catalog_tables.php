<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ক্যাটালগ: ক্যাটাগরি, ব্র্যান্ড, প্রোডাক্ট, ছবি, ভ্যারিয়েন্ট, রিভিউ।
     * (T) কলাম = translatable JSON {"en": "...", "bn": "..."} — spatie/laravel-translatable।
     */
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->json('name');                         // (T)
            $table->string('slug', 191)->unique();
            $table->string('image')->nullable();
            $table->string('tile_color', 9)->nullable();  // হোমপেজ টাইলের ব্যাকগ্রাউন্ড (#FCE6EE)
            $table->unsignedInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->boolean('show_on_home')->default(true);
            $table->json('seo_title')->nullable();        // (T)
            $table->json('seo_description')->nullable();  // (T)
            $table->timestamps();
        });

        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 191)->unique();
            $table->string('logo')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->foreignId('brand_id')->nullable()->constrained()->nullOnDelete();
            $table->json('name');                          // (T)
            $table->string('slug', 191)->unique();
            $table->string('sku', 64)->nullable()->unique();
            $table->json('short_description')->nullable(); // (T)
            $table->json('description')->nullable();       // (T)
            $table->decimal('price', 10, 2);
            $table->decimal('sale_price', 10, 2)->nullable();
            $table->decimal('cost_price', 10, 2)->nullable();
            $table->integer('stock')->default(0);
            $table->boolean('has_variants')->default(false);
            $table->unsignedInteger('weight_grams')->nullable();
            $table->boolean('is_featured')->default(false)->index();
            $table->boolean('require_advance')->default(false);
            $table->enum('status', ['draft', 'active', 'archived'])->default('draft')->index();
            $table->unsignedInteger('sort')->default(0);
            $table->json('seo_title')->nullable();          // (T)
            $table->json('seo_description')->nullable();    // (T)
            $table->string('og_image')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('product_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('alt')->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('sku', 64)->nullable()->unique();
            $table->json('options');                       // {"size":"XL","color":"Red"}
            $table->decimal('price', 10, 2)->nullable();   // NULL = প্রোডাক্টের দাম
            $table->decimal('sale_price', 10, 2)->nullable();
            $table->integer('stock')->default(0);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('customer_id')->nullable()->index(); // FK যোগ হবে ফেজ ২-এ (customers টেবিল)
            $table->string('name', 120);
            $table->string('avatar')->nullable();
            $table->unsignedTinyInteger('rating');
            $table->text('comment');
            $table->json('images')->nullable();
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending')->index();
            $table->boolean('show_on_home')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
        Schema::dropIfExists('product_variants');
        Schema::dropIfExists('product_images');
        Schema::dropIfExists('products');
        Schema::dropIfExists('brands');
        Schema::dropIfExists('categories');
    }
};
