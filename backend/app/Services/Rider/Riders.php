<?php

namespace App\Services\Rider;

use App\Models\Order;
use App\Models\RiderDeposit;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Order\OrderStatusService;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use App\Support\Permissions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * নিজের ডেলিভারি রাইডার (মডিউল riders, v1.28.0 — plan.md §১৪.জ-৬)।
 * - স্টাফ "Send to courier" → "Own rider" বেছে রাইডারকে দেন (শিপমেন্ট courier = rider, অর্ডার Shipped)।
 * - রাইডার নিজের পাতায় (My deliveries) Delivered / Couldn't deliver / Returned চাপেন।
 * - Delivered-এর COD রাইডারের হাতে; অফিসে জমা দিলে "Receive cash" → শিপমেন্ট COD received (হিসাবে ক্যাশ/বিকাশে)।
 * - প্রতি ডেলিভারির ফি (সেটিং riders.fee, ০ = নেই) রাইডার টাকা থেকে রেখে দেন: জমা = COD − ফি।
 */
class Riders
{
    public const MODULE = 'riders';

    public const ROLE = 'rider';

    public const FEE = 'riders.fee';

    public const METHODS = ['cash' => 'Cash', 'bkash' => 'bKash', 'nagad' => 'Nagad', 'bank' => 'Bank'];

    public function __construct(private SettingsRepository $settings, private OrderStatusService $status) {}

    public static function on(): bool
    {
        return Modules::enabled(self::MODULE);
    }

    /** সক্রিয় রাইডার (রোল rider) */
    public static function riders(): Collection
    {
        return User::role(self::ROLE)->where('type', User::TYPE_ADMIN)->where('is_active', true)->orderBy('name')->get();
    }

    public function fee(): float
    {
        return max(0, (float) $this->settings->get(self::FEE, 0));
    }

    /** রাইডারের হাতে থাকা শিপমেন্ট (এখনো ডেলিভারি হয়নি) */
    public static function active(int $riderId): Builder
    {
        return Shipment::where('courier', Shipment::RIDER)->where('rider_id', $riderId)->where('is_final', false);
    }

    /** ডেলিভারি হয়েছে, টাকা এখনো অফিসে জমা হয়নি */
    public static function unsettled(int $riderId): Builder
    {
        return Shipment::where('courier', Shipment::RIDER)->where('rider_id', $riderId)
            ->where('courier_status', 'delivered')->where('cod_settled', false);
    }

    /** রাইডারের কাছে অফিসের পাওনা (COD − ফি) */
    public static function cashInHand(int $riderId): float
    {
        return round((float) self::unsettled($riderId)->get()->sum(fn (Shipment $s) => (float) $s->cod_amount - (float) $s->delivery_fee), 2);
    }

    private function guard(Shipment $s, User $by): Order
    {
        if (! self::on()) {
            throw new RuntimeException('Own delivery riders are turned off.');
        }
        if ($s->courier !== Shipment::RIDER) {
            throw new RuntimeException('This parcel is not with your own rider.');
        }
        if ((int) $s->rider_id !== (int) $by->id && ! Permissions::allows($by, 'riders', 'edit')) {
            throw new RuntimeException('This parcel is with another rider.');
        }
        if ($s->is_final) {
            throw new RuntimeException('This parcel is already finished.');
        }

        return Order::withoutGlobalScope('branch')->findOrFail($s->order_id);
    }

    public function delivered(Shipment $s, User $by): void
    {
        $order = $this->guard($s, $by);
        DB::transaction(function () use ($s, $by, $order) {
            $this->status->change($order, Order::DELIVERED, 'Delivered by rider '.$s->rider?->name.($s->cod_amount > 0 ? ' — collected ৳'.number_format((float) $s->cod_amount) : ''), $by);
            $s->update(['courier_status' => 'delivered', 'is_final' => true, 'last_synced_at' => now()]);
        });
    }

    /** পৌঁছানো যায়নি (ফোন বন্ধ, বাসায় নেই...) — পার্সেল রাইডারের কাছেই থাকে, পরে আবার চেষ্টা */
    public function failed(Shipment $s, string $reason, User $by): void
    {
        $order = $this->guard($s, $by);
        $reason = mb_substr(trim($reason), 0, 200) ?: 'Could not deliver';
        $s->update(['attempts' => $s->attempts + 1, 'rider_note' => $reason, 'courier_status' => 'attempted', 'last_synced_at' => now()]);
        $order->histories()->create(['from_status' => $order->status, 'to_status' => $order->status, 'note' => 'Rider '.$s->rider?->name.': '.$reason, 'changed_by' => $by->id, 'source' => 'admin']);
    }

    /** কাস্টমার নেননি — পার্সেল দোকানে ফেরত */
    public function returned(Shipment $s, string $reason, User $by): void
    {
        $order = $this->guard($s, $by);
        DB::transaction(function () use ($s, $reason, $by, $order) {
            $this->status->change($order, Order::RETURNED, 'Returned by rider '.$s->rider?->name.($reason !== '' ? ': '.mb_substr($reason, 0, 200) : ''), $by);
            $s->update(['courier_status' => 'returned', 'is_final' => true, 'rider_note' => $reason ?: $s->rider_note, 'last_synced_at' => now()]);
        });
    }

    /** অফিসে টাকা জমা: বাছাই করা ডেলিভারিগুলোর COD received */
    public function deposit(User $rider, array $shipmentIds, string $method, ?string $note, User $by): RiderDeposit
    {
        if (! self::on()) {
            throw new RuntimeException('Own delivery riders are turned off.');
        }
        if (! array_key_exists($method, self::METHODS)) {
            throw new RuntimeException('Choose how the money was received.');
        }

        return DB::transaction(function () use ($rider, $shipmentIds, $method, $note, $by) {
            $rows = self::unsettled($rider->id)->whereKey($shipmentIds)->lockForUpdate()->get();
            if ($rows->isEmpty() || $rows->count() !== count(array_unique($shipmentIds))) {
                throw new RuntimeException('Some of these deliveries are not this rider\'s or are already received. Reload and try again.');
            }
            $amount = round((float) $rows->sum(fn (Shipment $s) => (float) $s->cod_amount - (float) $s->delivery_fee), 2);
            $d = RiderDeposit::create(['no' => 'RD-'.(((int) RiderDeposit::max('id')) + 1001), 'rider_id' => $rider->id, 'amount' => $amount,
                'shipments' => $rows->count(), 'method' => $method, 'note' => $note ? mb_substr(trim($note), 0, 255) : null, 'received_by' => $by->id]);
            foreach ($rows as $s) {
                // rider_deposit_id একই আপডেটে — হিসাবের পোস্টিং (AutoPoster::codSettled) জমার মাধ্যম দেখে
                $s->update(['cod_settled' => true, 'cod_settled_at' => now(), 'settlement_ref' => $d->no, 'rider_deposit_id' => $d->id]);
            }

            return $d;
        });
    }
}
