<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ফেজ ৬: কুরিয়ার (Pathao, Steadfast) শিপমেন্ট, API লগ, Pathao লোকেশন, ফ্রড চেক।
     * (NOT NULL সময়ের কলাম DATETIME — MariaDB TIMESTAMP auto-update এড়াতে)
     */
    public function up(): void
    {
        Schema::create('shipments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->enum('courier', ['pathao', 'steadfast', 'manual']);
            $table->string('courier_name', 50)->nullable();          // manual হলে কুরিয়ারের নাম
            $table->string('consignment_id', 64)->nullable()->index();
            $table->string('tracking_code', 64)->nullable()->index();
            $table->string('tracking_url')->nullable();
            $table->decimal('cod_amount', 12, 2)->default(0);
            $table->decimal('delivery_fee', 10, 2)->nullable();
            $table->string('courier_status', 50)->nullable();
            $table->boolean('is_final')->default(false)->index();     // ডেলিভারড/রিটার্ন — আর সিঙ্ক লাগবে না
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('sent_at');
            $table->dateTime('last_synced_at')->nullable();
            $table->boolean('cod_settled')->default(false)->index();
            $table->dateTime('cod_settled_at')->nullable();
            $table->string('settlement_ref', 100)->nullable();
            $table->timestamps();
        });

        Schema::create('courier_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('courier', 20);
            $table->string('action', 30);                              // create / status / webhook / token / fraud
            $table->json('request')->nullable();
            $table->json('response')->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('pathao_locations', function (Blueprint $table) {
            $table->id();
            $table->enum('type', ['city', 'zone', 'area']);
            $table->unsignedInteger('pathao_id');
            $table->unsignedInteger('parent_pathao_id')->nullable()->index();
            $table->string('name');
            $table->unique(['type', 'pathao_id']);
        });

        Schema::create('fraud_checks', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 15)->index();
            $table->unsignedInteger('total_parcels')->default(0);
            $table->unsignedInteger('delivered')->default(0);
            $table->unsignedInteger('returned')->default(0);
            $table->decimal('success_ratio', 5, 2)->nullable();
            $table->json('breakdown')->nullable();                     // {"pathao":{...},"internal":{...}}
            $table->json('sources_ok')->nullable();
            $table->unsignedTinyInteger('risk_score')->default(0);
            $table->enum('risk_level', ['new', 'safe', 'caution', 'risky']);
            $table->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('expires_at')->index();
            $table->timestamps();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreign('fraud_check_id')->references('id')->on('fraud_checks')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropForeign(['fraud_check_id']));
        Schema::dropIfExists('fraud_checks');
        Schema::dropIfExists('pathao_locations');
        Schema::dropIfExists('courier_logs');
        Schema::dropIfExists('shipments');
    }
};
