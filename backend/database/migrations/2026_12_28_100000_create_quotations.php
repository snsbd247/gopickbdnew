<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Quotation / Estimate (মডিউল quotations, plan.md §১৪.ট-৪) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotations', function (Blueprint $t) {
            $t->id();
            $t->string('quote_no', 20)->unique(); // QT-00001
            $t->string('token', 40)->unique(); // পাবলিক লিংক /q/{token}
            $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name', 120);
            $t->string('phone', 15)->index();
            $t->string('email', 191)->nullable();
            $t->string('address', 500)->nullable();
            $t->json('items'); // [{product_id, variant_id, name, variant_label, sku, unit, unit_price, qty, line_total}] — সেই দিনের দাম
            $t->decimal('subtotal', 12, 2)->default(0);
            $t->decimal('discount', 12, 2)->default(0);
            $t->decimal('vat', 12, 2)->default(0);
            $t->boolean('vat_inclusive')->default(true);
            $t->decimal('total', 12, 2)->default(0);
            $t->date('valid_until')->nullable();
            $t->string('status', 12)->default('draft')->index(); // draft, sent, accepted, rejected, converted (expired = তারিখ দেখে)
            $t->text('terms')->nullable();
            $t->string('note', 500)->nullable(); // ভেতরের নোট, কাস্টমার দেখে না
            $t->timestamp('sent_at')->nullable();
            $t->timestamp('answered_at')->nullable();
            $t->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Permissions::sync();
    }

    public function down(): void
    {
        Schema::dropIfExists('quotations');
    }
};
