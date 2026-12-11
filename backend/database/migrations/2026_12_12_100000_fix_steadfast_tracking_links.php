<?php

use App\Models\CourierLog;
use App\Models\Shipment;
use App\Services\Courier\SteadfastDriver;
use Illuminate\Database\Migrations\Migration;

/**
 * v1.16.2: Steadfast শিপমেন্টে ভুল ট্র্যাকিং লিংক (`steadfast.com.bd/t/<code>` — "This link is not available")।
 * পাঠানোর সময়কার লগ (`courier_logs`, action create) থেকে Steadfast-এর আসল `tracking_link` বসানো হয়; না পেলে ফাঁকা।
 * শুধু ডেটা ঠিক করা — টেবিল বদলায় না, তাই down() কিছু করে না।
 */
return new class extends Migration
{
    public function up(): void
    {
        Shipment::where('courier', 'steadfast')->where('tracking_url', 'like', '%steadfast.com.bd/t/%')
            ->each(function (Shipment $s) {
                $link = null;
                CourierLog::where('courier', 'steadfast')->where('action', 'create')
                    ->where(fn ($q) => $q->where('order_id', $s->order_id)->orWhereNull('order_id'))
                    ->orderByDesc('id')->limit(200)->get()
                    ->each(function (CourierLog $l) use ($s, &$link) {
                        $c = $l->response['consignment'] ?? null;
                        if (is_array($c) && (string) ($c['consignment_id'] ?? '') === (string) $s->consignment_id) {
                            $link = SteadfastDriver::trackingLink($c['tracking_link'] ?? null);

                            return false;
                        }
                    });
                $s->update(['tracking_url' => $link]);
            });
    }

    public function down(): void {}
};
