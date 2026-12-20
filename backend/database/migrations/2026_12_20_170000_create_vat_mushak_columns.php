<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** VAT Mushak (মডিউল vat_mushak, v1.30.0 — plan.md §১৪.জ-৮): BIN আর কেনায় দেয়া VAT */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', fn (Blueprint $t) => $t->string('bin', 20)->nullable()->after('business_name'));   // ক্রেতার BIN (Mushak 6.3)
        Schema::table('suppliers', fn (Blueprint $t) => $t->string('bin', 20)->nullable()->after('name'));            // সরবরাহকারীর BIN (Mushak 6.1)
        Schema::table('purchases', function (Blueprint $t) {
            $t->string('supplier_invoice', 50)->nullable()->after('supplier_id');   // সরবরাহকারীর চালান/Mushak 6.3 নম্বর
            $t->decimal('vat_amount', 12, 2)->default(0)->after('other_cost');      // বিলের ভেতরে থাকা VAT (input VAT) — total বদলায় না
        });
    }

    public function down(): void
    {
        Schema::table('purchases', fn (Blueprint $t) => $t->dropColumn(['supplier_invoice', 'vat_amount']));
        Schema::table('suppliers', fn (Blueprint $t) => $t->dropColumn('bin'));
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn('bin'));
    }
};
