<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/** পুরো সফটওয়্যারের ফ্লো চেকের সংশোধন (v1.56.0) */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('return_requests', 'pos_session_id')) {
            Schema::table('return_requests', function (Blueprint $t) {
                $t->unsignedBigInteger('pos_session_id')->nullable()->after('refund_reference')->index(); // ক্যাশ কোন শিফটের ড্রয়ার থেকে
            });
        }
        if (! Schema::hasColumn('orders', 'request_key')) {
            Schema::table('orders', function (Blueprint $t) {
                $t->string('request_key', 64)->nullable(); // একই চেকআউট দুবার এলে একটাই অর্ডার
            });
        }
        if (! Schema::hasIndex('orders', ['request_key'], 'unique')) { // আলাদা: আগেরবার মাঝপথে থামলেও index বসে
            Schema::table('orders', fn (Blueprint $t) => $t->unique('request_key'));
        }
        // চলমান stock count: system_qty এখন "গোনার সময়ের পরিমাণ"; আগের ভার্সনে গোনা লাইনে এখনকার পরিমাণ বসে (আগের নিয়মের সমান)
        DB::statement("update stock_count_items i join stock_counts c on c.id = i.stock_count_id
            left join warehouse_stocks w on w.warehouse_id = c.warehouse_id and w.product_id = i.product_id and w.vkey = coalesce(i.product_variant_id, 0)
            set i.system_qty = coalesce(w.qty, 0) where c.status = 'draft' and i.counted_qty is not null");
        $this->keepOpeningTimes();
        $this->hideEmployeeDocuments();
    }

    /**
     * MariaDB টেবিলের প্রথম timestamp কলামে নিজে থেকে ON UPDATE বসায়: শিফট বন্ধ করলেই opened_at "এখন" হয়ে যেত (SR-এর visited_at-ও)।
     * নিয়মটা তোলা, আর আগের সারিতে সারি তৈরির সময়টাই ফেরত (খোলা/ভিজিট কখনো তার পরে হয় না)।
     */
    private function keepOpeningTimes(): void
    {
        foreach (['pos_sessions' => 'opened_at', 'sr_visits' => 'visited_at'] as $table => $col) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            DB::statement("alter table {$table} modify {$col} timestamp not null default current_timestamp()");
            DB::statement("update {$table} set {$col} = created_at where created_at is not null and {$col} > created_at");
        }
    }

    /** কর্মীর NID কপি, CV, চুক্তি: সবার জন্য খোলা ফোল্ডার থেকে private-এ (path একই থাকে, DB বদলায় না) */
    private function hideEmployeeDocuments(): void
    {
        $from = Storage::disk('public');
        $to = Storage::disk('local');
        foreach (DB::table('employees')->whereNotNull('documents')->pluck('documents') as $json) {
            foreach ((array) json_decode((string) $json, true) as $path) {
                if (! is_string($path) || ! preg_match('#^employees/docs/[A-Za-z0-9][A-Za-z0-9._-]*$#', $path) || ! $from->exists($path)) {
                    continue;
                }
                if (! $to->exists($path)) {
                    $to->put($path, $from->get($path));
                }
                if ($to->exists($path) && $to->size($path) === $from->size($path)) { // পুরোটা কপি হয়েছে, তবেই আগেরটা মোছা
                    $from->delete($path);
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('return_requests', 'pos_session_id')) {
            Schema::table('return_requests', fn (Blueprint $t) => $t->dropColumn('pos_session_id'));
        }
        if (Schema::hasColumn('orders', 'request_key')) {
            Schema::table('orders', fn (Blueprint $t) => $t->dropColumn('request_key'));
        }
    }
};
