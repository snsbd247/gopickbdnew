<?php

use Illuminate\Database\Migrations\Migration;

/**
 * রোলের পার্মিশন (মালিকের অনুরোধ 2026-12-04): প্রতিটা মেন্যুর View/Add/Edit/Delete/Export পার্মিশন তৈরি,
 * আর আগের (কোডে বাঁধা) রোলগুলোকে ঠিক আগের মতো টিক দেয়া — কারো অ্যাক্সেস বদলায় না।
 * নতুন পার্মিশন পরে যোগ হলে App\Support\Permissions::sync() শুধু নতুনগুলোই দেয়।
 */
return new class extends Migration
{
    public function up(): void
    {
        \App\Support\Permissions::sync();
    }

    public function down(): void
    {
        // পার্মিশনের সারিগুলো থাকে — রোলের টিক মুছে ফেলা নিরাপদ নয়
    }
};
