<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

/** Field sales / SR (মডিউল field_sales, v1.32.0 — plan.md §১৪.জ-১০): রুট, দোকান ভিজিট, মাসের টার্গেট, অর্ডারের source "field" */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sr_routes', function (Blueprint $t) {
            $t->id();
            $t->string('name', 100);
            $t->foreignId('sr_id')->nullable()->constrained('users')->nullOnDelete();
            $t->json('days')->nullable();                     // ['sat','sun',...] — খালি = যেকোনো দিন
            $t->string('note', 255)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('sr_route_customers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sr_route_id')->constrained()->cascadeOnDelete();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('sort')->default(0);
            $t->unique(['sr_route_id', 'customer_id']);
        });

        Schema::create('sr_visits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sr_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->foreignId('sr_route_id')->nullable()->constrained()->nullOnDelete();
            $t->enum('result', ['ordered', 'no_order', 'closed']);
            $t->string('reason', 255)->nullable();
            $t->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $t->decimal('lat', 10, 7)->nullable();
            $t->decimal('lng', 10, 7)->nullable();
            $t->timestamp('visited_at')->index();
            $t->timestamps();
            $t->index(['sr_id', 'visited_at']);
        });

        Schema::create('sr_targets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sr_id')->constrained('users')->cascadeOnDelete();
            $t->char('month', 7);                             // 2026-12
            $t->decimal('amount', 12, 2);
            $t->timestamps();
            $t->unique(['sr_id', 'month']);
        });

        // দোকানের (আউটলেট) ঠিকানা — SR-এর অর্ডারে ডেলিভারির ঠিকানা
        Schema::table('customers', function (Blueprint $t) {
            $t->string('address', 255)->nullable()->after('business_name');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE orders MODIFY source ENUM('website','landing_page','whatsapp','facebook','phone','admin','pos','subscription','field') NOT NULL");
        }

        Role::findOrCreate('sr', 'web');
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::table('orders')->where('source', 'field')->update(['source' => 'admin']);
            DB::statement("ALTER TABLE orders MODIFY source ENUM('website','landing_page','whatsapp','facebook','phone','admin','pos','subscription') NOT NULL");
        }
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn('address'));
        Schema::dropIfExists('sr_targets');
        Schema::dropIfExists('sr_visits');
        Schema::dropIfExists('sr_route_customers');
        Schema::dropIfExists('sr_routes');
    }
};
