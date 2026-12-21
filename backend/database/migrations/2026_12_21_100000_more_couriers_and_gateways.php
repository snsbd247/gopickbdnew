<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * More couriers (RedX, Paperfly, eCourier) আর More payment gateways (SSLCommerz, Nagad) — v1.34.0।
 * শুধু ENUM-এ নতুন মান যোগ; কোনো কলাম বা ডেটা বদলায় না।
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }
        DB::statement("ALTER TABLE shipments MODIFY courier ENUM('pathao','steadfast','manual','rider','redx','paperfly','ecourier') NOT NULL");
        DB::statement("ALTER TABLE orders MODIFY payment_method ENUM('cod','bkash','pos','sslcommerz','nagad') NOT NULL DEFAULT 'cod'");
        DB::statement("ALTER TABLE payments MODIFY method ENUM('bkash_pgw','cod','sslcommerz','nagad') NOT NULL DEFAULT 'bkash_pgw'");
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }
        DB::table('shipments')->whereIn('courier', ['redx', 'paperfly', 'ecourier'])->update(['courier' => 'manual']);
        DB::statement("ALTER TABLE shipments MODIFY courier ENUM('pathao','steadfast','manual','rider') NOT NULL");
        DB::table('orders')->whereIn('payment_method', ['sslcommerz', 'nagad'])->update(['payment_method' => 'bkash']);
        DB::statement("ALTER TABLE orders MODIFY payment_method ENUM('cod','bkash','pos') NOT NULL DEFAULT 'cod'");
        DB::table('payments')->whereIn('method', ['sslcommerz', 'nagad'])->update(['method' => 'bkash_pgw']);
        DB::statement("ALTER TABLE payments MODIFY method ENUM('bkash_pgw','cod') NOT NULL DEFAULT 'bkash_pgw'");
    }
};
