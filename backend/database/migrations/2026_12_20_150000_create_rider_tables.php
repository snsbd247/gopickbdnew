<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Own delivery riders (মডিউল riders, v1.28.0 — plan.md §১৪.জ-৬) */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE shipments MODIFY courier ENUM('pathao','steadfast','manual','rider') NOT NULL");
        }
        Schema::table('shipments', function (Blueprint $t) {
            $t->foreignId('rider_id')->nullable()->after('courier_name')->constrained('users')->nullOnDelete();
            $t->unsignedTinyInteger('attempts')->default(0)->after('rider_id');      // "পৌঁছানো যায়নি" কতবার
            $t->string('rider_note', 255)->nullable()->after('attempts');            // রাইডারের শেষ নোট
            $t->unsignedBigInteger('rider_deposit_id')->nullable()->index()->after('settlement_ref');
        });

        Schema::create('rider_deposits', function (Blueprint $t) {
            $t->id();
            $t->string('no', 20)->unique();                                          // RD-1001
            $t->foreignId('rider_id')->constrained('users')->restrictOnDelete();
            $t->decimal('amount', 12, 2);
            $t->unsignedInteger('shipments')->default(0);
            $t->string('method', 20)->default('cash');                               // cash / bkash / nagad / bank
            $t->string('note', 255)->nullable();
            $t->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        \Spatie\Permission\Models\Role::findOrCreate('rider', 'web');
    }

    public function down(): void
    {
        Schema::dropIfExists('rider_deposits');
        Schema::table('shipments', function (Blueprint $t) {
            $t->dropConstrainedForeignId('rider_id');
            $t->dropColumn(['attempts', 'rider_note', 'rider_deposit_id']);
        });
        if (DB::getDriverName() === 'mysql') {
            DB::table('shipments')->where('courier', 'rider')->update(['courier' => 'manual']);
            DB::statement("ALTER TABLE shipments MODIFY courier ENUM('pathao','steadfast','manual') NOT NULL");
        }
    }
};
