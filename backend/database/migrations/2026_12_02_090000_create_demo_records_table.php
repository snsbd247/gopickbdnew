<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ডেমো ডাটার তালিকা — `demo:purge` এক কমান্ডে মোছে; ডেমো অর্ডারে মেসেজ/কুরিয়ার/CAPI বন্ধ থাকে */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demo_records', function (Blueprint $table) {
            $table->id();
            $table->string('record_type', 60);
            $table->unsignedBigInteger('record_id');
            $table->unique(['record_type', 'record_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demo_records');
    }
};
