<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Fixed assets (মডিউল fixed_assets, plan.md §১৪.ট-৮): স্থায়ী সম্পদ, মাসিক অবচয়, বিক্রি/বাতিল */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fixed_assets', function (Blueprint $t) {
            $t->id();
            $t->string('asset_no', 20)->unique();       // FA-00001
            $t->string('name', 150);
            $t->string('category', 30)->index();
            $t->string('serial', 100)->nullable();
            $t->foreignId('branch_id')->nullable()->index()->constrained()->nullOnDelete();
            $t->foreignId('employee_id')->nullable()->constrained()->nullOnDelete(); // কার কাছে আছে
            $t->date('purchase_date');
            $t->date('book_date');                      // খাতায় ওঠার তারিখ (আগের সম্পদ হলে আলাদা)
            $t->decimal('cost', 14, 2);
            $t->decimal('salvage', 14, 2)->default(0);
            $t->decimal('life_years', 5, 2)->default(0); // 0 = অবচয় নেই (যেমন জমি)
            $t->decimal('opening_depreciation', 14, 2)->default(0);
            $t->decimal('accumulated', 14, 2)->default(0); // আগেরটা + পোস্ট করা সব মাস
            $t->string('bought_with', 10);              // money / supplier / opening
            $t->foreignId('account_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('supplier_id')->nullable()->constrained()->restrictOnDelete();
            $t->decimal('supplier_paid', 14, 2)->default(0);
            $t->string('status', 15)->default('active')->index(); // active / sold / written_off
            $t->date('disposed_on')->nullable();
            $t->decimal('disposal_amount', 14, 2)->nullable();
            $t->string('note', 1000)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('fixed_asset_depreciations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('fixed_asset_id')->constrained()->cascadeOnDelete();
            $t->date('month');                          // মাসের ১ তারিখ
            $t->decimal('amount', 14, 2);
            $t->timestamp('created_at')->nullable();
            $t->unique(['fixed_asset_id', 'month']);
        });
        Schema::create('fixed_asset_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('fixed_asset_id')->constrained()->cascadeOnDelete();
            $t->date('paid_on');
            $t->decimal('amount', 14, 2);
            $t->foreignId('account_id')->nullable()->constrained()->nullOnDelete();
            $t->string('reference', 100)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Permissions::sync();
    }

    public function down(): void
    {
        Schema::dropIfExists('fixed_asset_payments');
        Schema::dropIfExists('fixed_asset_depreciations');
        Schema::dropIfExists('fixed_assets');
    }
};
