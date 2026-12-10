<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** কাস্টমারের অর্ডার বাতিলে OTP (অর্ডারের মোবাইল নম্বরে) — purpose-এ `cancel` যোগ */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE otp_codes MODIFY purpose ENUM('register','login','reset','cancel') NOT NULL");
    }

    public function down(): void
    {
        DB::table('otp_codes')->where('purpose', 'cancel')->delete();
        DB::statement("ALTER TABLE otp_codes MODIFY purpose ENUM('register','login','reset') NOT NULL");
    }
};
