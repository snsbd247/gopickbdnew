<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * নিরাপত্তা অডিট (2026-12-03):
 * ১. ভেন্ডর আর কর্মীর NID/টাকা পাওয়ার অ্যাকাউন্ট DB-তে encrypted (মডেলে `encrypted` cast) — কলাম text করে পুরনো মান encrypt।
 * ২. চেকআউটে অন্যের ফোন দিয়ে ভুলভাবে যুক্ত হওয়া কাস্টমার রেকর্ড আলাদা করা: অ্যাকাউন্টের OTP-যাচাই করা ফোন ≠ কাস্টমারের ফোন হলে user_id মুছে ফেলা।
 */
return new class extends Migration
{
    private const COLUMNS = [
        'vendors' => ['nid', 'payout_account', 'payout_details'],
        'employees' => ['nid', 'salary_account'],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $cols) {
            Schema::table($table, function (Blueprint $t) use ($cols) {
                foreach ($cols as $c) {
                    $t->text($c)->nullable()->change();
                }
            });
            foreach (DB::table($table)->select(['id', ...$cols])->get() as $row) {
                $set = [];
                foreach ($cols as $c) {
                    if ($row->{$c} !== null && $row->{$c} !== '' && ! $this->isEncrypted($row->{$c})) {
                        $set[$c] = Crypt::encryptString($row->{$c});
                    }
                }
                if ($set) {
                    DB::table($table)->where('id', $row->id)->update($set);
                }
            }
        }

        DB::table('customers')->whereNotNull('customers.user_id')
            ->whereNotExists(fn ($q) => $q->from('users')->whereColumn('users.id', 'customers.user_id')
                ->whereColumn('users.phone', 'customers.phone')->whereNotNull('users.phone_verified_at'))
            ->update(['user_id' => null]);
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $table => $cols) {
            foreach (DB::table($table)->select(['id', ...$cols])->get() as $row) {
                $set = [];
                foreach ($cols as $c) {
                    if ($row->{$c} !== null && $this->isEncrypted($row->{$c})) {
                        $set[$c] = mb_substr(Crypt::decryptString($row->{$c}), 0, 190);
                    }
                }
                if ($set) {
                    DB::table($table)->where('id', $row->id)->update($set);
                }
            }
            Schema::table($table, function (Blueprint $t) use ($cols) {
                foreach ($cols as $c) {
                    $t->string($c, 191)->nullable()->change();
                }
            });
        }
    }

    private function isEncrypted(string $v): bool
    {
        try {
            Crypt::decryptString($v);

            return true;
        } catch (\Throwable) {
            return false;
        }
    }
};
