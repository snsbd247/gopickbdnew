<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** অ্যাপয়েন্টমেন্ট (মডিউল appointments) আর সার্ভিস চুক্তি (মডিউল contracts) — plan.md §১৪.ঠ ৯, ১০ */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointment_services', function (Blueprint $t) {
            $t->id();
            $t->string('name', 160);
            $t->string('description', 500)->nullable();
            $t->unsignedSmallInteger('minutes')->default(30);
            $t->decimal('price', 12, 2)->nullable(); // খালি = দাম দেখায় না
            $t->boolean('is_online')->default(true); // বুকিং পাতায় দেখায়
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('sort')->default(0);
            $t->timestamps();
        });
        Schema::create('appointment_service_user', function (Blueprint $t) { // কারা করে; কেউ না থাকলে "একসাথে কয়জন" সেটিং
            $t->foreignId('appointment_service_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->primary(['appointment_service_id', 'user_id']);
        });
        Schema::create('appointments', function (Blueprint $t) {
            $t->id();
            $t->string('token', 16)->unique(); // কাস্টমারের পাতা /a/{token}
            $t->foreignId('appointment_service_id')->nullable()->constrained()->nullOnDelete();
            $t->string('service_name', 160);
            $t->foreignId('staff_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name', 120);
            $t->string('phone', 20)->index();
            $t->string('plate', 40)->nullable(); // গ্যারেজ
            $t->dateTime('starts_at')->index();
            $t->dateTime('ends_at');
            $t->string('status', 12)->default('booked')->index(); // booked | confirmed | arrived | done | no_show | cancelled
            $t->string('source', 10)->default('staff'); // online | staff
            $t->string('note', 500)->nullable();        // কাস্টমারের কথা
            $t->string('staff_note', 500)->nullable();
            $t->foreignId('repair_job_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('reminded_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('contracts', function (Blueprint $t) {
            $t->id();
            $t->string('contract_no', 20)->unique();
            $t->foreignId('customer_id')->constrained()->restrictOnDelete();
            $t->string('kind', 10)->default('fixed'); // fixed = নির্দিষ্ট টাকা; garage = মাসের সব জব কার্ড এক বিলে
            $t->string('title', 200);
            $t->decimal('amount', 12, 2)->default(0);
            $t->unsignedTinyInteger('every_months')->default(1); // 1, 3, 6, 12
            $t->unsignedTinyInteger('bill_day')->default(1);     // মাসের কত তারিখে (1–28)
            $t->date('starts_on');
            $t->date('ends_on')->nullable();
            $t->date('next_bill_on')->nullable()->index();
            $t->string('status', 10)->default('active'); // active | paused | ended
            $t->boolean('sms_bill')->default(false);
            $t->text('terms')->nullable();
            $t->string('note', 1000)->nullable();
            $t->foreignId('warehouse_id')->nullable()->constrained()->nullOnDelete();
            $t->date('warned_for')->nullable(); // কোন শেষ তারিখের সতর্কতা দেয়া হয়েছে
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('contract_bills', function (Blueprint $t) {
            $t->id();
            $t->foreignId('contract_id')->constrained()->cascadeOnDelete();
            $t->string('bill_no', 20)->unique();
            $t->date('period_from');
            $t->date('period_to');
            $t->decimal('amount', 14, 2);
            $t->json('order_ids'); // fixed: একটা ইনভয়েস; garage: মাসের কার্ডগুলোর ইনভয়েস
            $t->timestamps();
            $t->unique(['contract_id', 'period_from']); // এক সময়ের বিল একবার
        });
        Schema::table('vehicles', fn (Blueprint $t) => $t->foreignId('contract_id')->nullable()->after('customer_id')->constrained()->nullOnDelete());
        Schema::table('garage_cards', fn (Blueprint $t) => $t->foreignId('contract_id')->nullable()->after('vehicle_id')->constrained()->nullOnDelete());
        // পণ্য ছাড়া বিল (contract, membership, rental): আয় "Service income"-এ
        Schema::table('orders', fn (Blueprint $t) => $t->string('service_kind', 20)->nullable()->after('source'));
        // আগে enum ছিল; নতুন কাজের OTP-র জন্য (appointment...) সাধারণ লেখা
        Schema::table('otp_codes', fn (Blueprint $t) => $t->string('purpose', 30)->change());
        if (Schema::hasTable('permissions')) {
            Permissions::sync();
        }
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn('service_kind'));
        Schema::table('garage_cards', fn (Blueprint $t) => $t->dropConstrainedForeignId('contract_id'));
        Schema::table('vehicles', fn (Blueprint $t) => $t->dropConstrainedForeignId('contract_id'));
        foreach (['contract_bills', 'contracts', 'appointments', 'appointment_service_user', 'appointment_services'] as $x) {
            Schema::dropIfExists($x);
        }
    }
};
