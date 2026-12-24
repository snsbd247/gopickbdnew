<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * মডিউল biometric (2026-12-24): আঙুলের ছাপের হাজিরা মেশিন (ZKTeco ইত্যাদি)।
 * মেশিন নিজে পাঠায় (ADMS / Cloud Server, /iclock/cdata) বা USB ফাইল আপলোড → attendance_punches → attendances।
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 100);
            $table->string('serial_no', 40)->unique();
            $table->boolean('is_active')->default(true);
            // push = মেশিন নিজে পাঠায় (ADMS); pull = সার্ভার মেশিন থেকে টেনে আনে (public IP + port forward, ZK TCP 4370)
            $table->string('mode', 10)->default('push');
            $table->string('host', 191)->nullable();
            $table->unsignedSmallInteger('port')->default(4370);
            $table->text('comm_key')->nullable(); // encrypted
            $table->timestamp('last_pull_at')->nullable();
            $table->string('last_error', 255)->nullable();
            $table->string('attlog_stamp', 40)->nullable(); // মেশিন শেষ কোন পর্যন্ত পাঠিয়েছে
            $table->timestamp('last_seen_at')->nullable();
            $table->string('last_ip', 45)->nullable();
            $table->string('info', 255)->nullable(); // ফার্মওয়্যার/মডেল (মেশিন যা জানায়)
            $table->timestamps();
        });

        Schema::create('attendance_punches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_device_id')->constrained()->cascadeOnDelete();
            $table->string('device_user_id', 30);
            $table->dateTime('punched_at');
            $table->unsignedTinyInteger('punch_state')->nullable(); // 0 in, 1 out ... (মেশিনের কী)
            $table->unsignedTinyInteger('verify_type')->nullable(); // 1 আঙুল, 15 মুখ, 0 পাসওয়ার্ড ...
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source', 10)->default('adms'); // adms | usb
            $table->timestamps();
            $table->unique(['attendance_device_id', 'device_user_id', 'punched_at'], 'punch_unique');
            $table->index('device_user_id');
            $table->index(['employee_id', 'punched_at']);
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->string('device_user_id', 30)->nullable()->unique()->after('employee_code');
        });

        Schema::table('attendances', function (Blueprint $table) {
            $table->enum('source', ['manual', 'import', 'self', 'device'])->default('manual')->change();
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->enum('source', ['manual', 'import', 'self'])->default('manual')->change();
        });
        Schema::table('employees', function (Blueprint $table) {
            $table->dropUnique(['device_user_id']);
            $table->dropColumn('device_user_id');
        });
        Schema::dropIfExists('attendance_punches');
        Schema::dropIfExists('attendance_devices');
    }
};
