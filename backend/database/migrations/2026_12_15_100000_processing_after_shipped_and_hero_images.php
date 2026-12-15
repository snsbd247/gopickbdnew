<?php

use App\Models\LandingPage;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * v1.21.0:
 * ১) Processing এখন Shipped-এর পরের ধাপ (কুরিয়ার ডেলিভারি করছে)। আগের নিয়মে যেগুলো পাঠানোর আগেই
 *    Processing-এ ছিল (কুরিয়ারে যায়নি) সেগুলো Confirmed-এ ফেরে, যাতে কুরিয়ারে পাঠানো যায়।
 * ২) ল্যান্ডিং পেজের Hero-র একক ছবি → ছবির তালিকা।
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('orders')->where('status', 'processing')->whereNull('shipped_at')
            ->whereNotExists(fn ($q) => $q->from('shipments')->whereColumn('shipments.order_id', 'orders.id')->where('is_final', false))
            ->orderBy('id')->get(['id'])->each(function ($o) {
                DB::table('orders')->where('id', $o->id)->update(['status' => 'confirmed']);
                DB::table('order_status_histories')->insert([
                    'order_id' => $o->id, 'from_status' => 'processing', 'to_status' => 'confirmed', 'source' => 'system',
                    'note' => 'Processing now means "courier is delivering" — moved back to Confirmed (not sent yet)', 'created_at' => now(),
                ]);
            });

        DB::table('landing_pages')->whereNotNull('sections')->get(['id', 'sections'])->each(function ($p) {
            $old = json_decode($p->sections, true);
            $new = is_array($old) ? LandingPage::heroImages($old) : $old;
            if ($new !== $old) {
                DB::table('landing_pages')->where('id', $p->id)->update(['sections' => json_encode($new)]);
            }
        });
    }

    public function down(): void {}
};
