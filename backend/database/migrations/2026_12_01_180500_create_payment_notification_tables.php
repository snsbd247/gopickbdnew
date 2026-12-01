<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ফেজ ৫: বিকাশ PGW পেমেন্ট, মেসেজ লগ (WhatsApp/SMS), মেসেজ টেমপ্লেট।
     * (NOT NULL সময়ের কলাম DATETIME — MariaDB TIMESTAMP auto-update এড়াতে)
     */
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->enum('method', ['bkash_pgw', 'cod'])->default('bkash_pgw');
            $table->enum('purpose', ['full', 'advance', 'delivery_charge'])->default('full');
            $table->decimal('amount', 10, 2);
            $table->string('gateway_payment_id', 100)->nullable()->unique();
            $table->string('trx_id', 64)->nullable()->unique();
            $table->string('payer_reference', 20)->nullable();
            $table->enum('status', ['initiated', 'completed', 'failed', 'cancelled', 'refunded'])->default('initiated')->index();
            $table->string('refund_trx_id', 64)->nullable();
            $table->foreignId('refunded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('raw')->nullable();
            $table->timestamps();
        });

        Schema::create('notification_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('phone', 15)->index();
            $table->enum('channel', ['whatsapp', 'sms', 'email']);
            $table->string('provider', 30)->nullable();               // bulksmsbd / greenweb / meta / log
            $table->string('template_key', 50)->nullable();
            $table->text('message')->nullable();
            $table->enum('status', ['queued', 'sent', 'delivered', 'read', 'failed'])->default('queued')->index();
            $table->string('provider_message_id', 191)->nullable()->index();
            $table->text('error')->nullable();
            $table->foreignId('fallback_of')->nullable()->constrained('notification_logs')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('message_templates', function (Blueprint $table) {
            $table->id();
            $table->string('key', 50);                                // order_placed, order_confirmed ...
            $table->enum('channel', ['sms', 'whatsapp']);
            $table->enum('locale', ['en', 'bn']);
            $table->string('whatsapp_template_name', 100)->nullable(); // Meta-তে অনুমোদিত টেমপ্লেটের নাম
            $table->text('body');                                     // SMS লেখা / WhatsApp প্যারামিটারের ক্রম
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['key', 'channel', 'locale']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_templates');
        Schema::dropIfExists('notification_logs');
        Schema::dropIfExists('payments');
    }
};
