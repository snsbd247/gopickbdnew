<?php

namespace App\Services\FieldSales;

use App\Models\Customer;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\SrRoute;
use App\Models\SrTarget;
use App\Models\SrVisit;
use App\Models\User;
use App\Services\Order\OrderService;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use App\Support\Phone;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Field sales / SR (মডিউল field_sales, plan.md §১৪.জ-১০)।
 * SR মোবাইলে আজকের রুটের দোকানে যায়: অর্ডার নেয় (orders টেবিলেই, source = field, দাম সার্ভারে — ডিলার হলে ডিলার দাম),
 * অথবা "অর্ডার নেই" (কারণসহ) / "দোকান বন্ধ"। নতুন দোকান যোগ। মাসের টার্গেট আর অগ্রগতি।
 */
class FieldSales
{
    public const MODULE = 'field_sales';

    public const ROLE = 'sr';

    public const ZONE = 'field.zone_id';           // SR-এর অর্ডারের ডেলিভারি এলাকা (চার্জ এখান থেকে)

    public const FREE_DELIVERY = 'field.free_delivery'; // '1' = SR-এর অর্ডারে ডেলিভারি চার্জ নেই

    public const NO_ORDER_REASONS = ['Enough stock', 'Owner not present', 'Price too high', 'Will order next visit', 'Buys from another company', 'Other'];

    public function __construct(private SettingsRepository $settings) {}

    public static function on(): bool
    {
        return Modules::enabled(self::MODULE);
    }

    /** সব SR (সক্রিয়) */
    public static function srs(): Collection
    {
        return User::role(self::ROLE)->where('is_active', true)->orderBy('name')->get();
    }

    public static function dayKey(?Carbon $d = null): string
    {
        return strtolower(($d ?? now())->format('D')); // sat, sun ...
    }

    /** SR-এর রুট — আজকের দিনেরগুলো আগে */
    public function routes(User $sr): Collection
    {
        $day = self::dayKey();

        return SrRoute::where('sr_id', $sr->id)->where('is_active', true)->withCount('customers')->orderBy('name')->get()
            ->sortBy(fn (SrRoute $r) => $r->runsOn($day) ? 0 : 1)->values();
    }

    /** রুটের দোকান + আজ গেছে কিনা */
    public function outlets(User $sr, SrRoute $route): Collection
    {
        abort_unless((int) $route->sr_id === (int) $sr->id, 403);
        $visits = SrVisit::where('sr_id', $sr->id)->where('visited_at', '>=', now()->startOfDay())
            ->whereIn('customer_id', $route->customers()->pluck('customers.id'))
            ->latest('visited_at')->get()->unique('customer_id')->keyBy('customer_id');

        return $route->customers()->get()->map(fn (Customer $c) => ['customer' => $c, 'visit' => $visits->get($c->id)]);
    }

    private function zone(): DeliveryZone
    {
        $id = (int) $this->settings->get(self::ZONE);
        $z = ($id ? DeliveryZone::where('is_active', true)->find($id) : null) ?? DeliveryZone::where('is_active', true)->orderBy('id')->first();
        if (! $z) {
            throw new RuntimeException('No delivery area is set up. Add one in Settings → Delivery zones.');
        }

        return $z;
    }

    private function ownRoute(User $sr, ?int $routeId): ?SrRoute
    {
        return $routeId ? SrRoute::where('sr_id', $sr->id)->find($routeId) : null;
    }

    /**
     * দোকানের অর্ডার। $items = [['product_id' => , 'variant_id' => , 'qty' => ]]
     */
    public function takeOrder(User $sr, Customer $c, array $items, ?int $routeId = null, ?string $note = null, ?float $lat = null, ?float $lng = null): Order
    {
        if (! self::on()) {
            throw new RuntimeException('Field sales is turned off.');
        }
        $items = array_values(array_filter($items, fn ($i) => ! empty($i['product_id']) && (float) ($i['qty'] ?? 0) > 0));
        if (! $items) {
            throw new RuntimeException('Add at least one product.');
        }
        $address = trim((string) $c->address) ?: (string) Order::where('customer_id', $c->id)->latest('id')->value('address');
        if ($address === '') {
            throw new RuntimeException('This shop has no address. Edit the shop and add its address first.');
        }

        return DB::transaction(function () use ($sr, $c, $items, $routeId, $note, $lat, $lng, $address) {
            $order = app(OrderService::class)->place([
                'name' => $c->business_name ?: $c->name, 'phone' => $c->phone, 'address' => $address,
                'delivery_zone_id' => $this->zone()->id, 'items' => $items,
                'note' => trim('SR order by '.$sr->name.($note ? ' — '.$note : '')),
            ], Order::SOURCE_FIELD, [
                'created_by' => $sr->id, 'free_delivery' => $this->settings->get(self::FREE_DELIVERY) === '1',
            ]);
            SrVisit::create(['sr_id' => $sr->id, 'customer_id' => $c->id, 'sr_route_id' => $this->ownRoute($sr, $routeId)?->id,
                'result' => 'ordered', 'order_id' => $order->id, 'reason' => $note ? mb_substr($note, 0, 255) : null,
                'lat' => $lat, 'lng' => $lng, 'visited_at' => now()]);

            return $order;
        });
    }

    public function noOrder(User $sr, Customer $c, string $result, ?string $reason, ?int $routeId = null, ?float $lat = null, ?float $lng = null): SrVisit
    {
        if (! in_array($result, ['no_order', 'closed'], true)) {
            throw new RuntimeException('Unknown visit result.');
        }

        return SrVisit::create(['sr_id' => $sr->id, 'customer_id' => $c->id, 'sr_route_id' => $this->ownRoute($sr, $routeId)?->id,
            'result' => $result, 'reason' => $reason ? mb_substr($reason, 0, 255) : null, 'lat' => $lat, 'lng' => $lng, 'visited_at' => now()]);
    }

    /** SR নতুন দোকান যোগ করে (একই ফোনের কাস্টমার থাকলে সেটাই) — রুটে বসে যায় */
    public function addOutlet(User $sr, string $shop, string $owner, string $phone, string $address, ?int $routeId): Customer
    {
        $p = Phone::normalize($phone);
        if (! $p) {
            throw new RuntimeException('Enter a valid mobile number (01XXXXXXXXX).');
        }
        $c = Customer::firstOrNew(['phone' => $p]);
        $c->fill(['name' => $c->name ?: $owner, 'business_name' => $c->business_name ?: $shop, 'address' => $c->address ?: $address])->save();
        if ($route = $this->ownRoute($sr, $routeId)) {
            $route->customers()->syncWithoutDetaching([$c->id => ['sort' => (int) $route->customers()->count() + 1]]);
        }

        return $c;
    }

    public static function month(?string $m = null): array
    {
        $d = $m && preg_match('/^\d{4}-\d{2}$/', $m) ? Carbon::createFromFormat('Y-m-d', $m.'-01') : now();

        return [$d->copy()->startOfMonth(), $d->copy()->endOfMonth(), $d->format('Y-m')];
    }

    public function setTarget(User $sr, string $month, float $amount): void
    {
        SrTarget::updateOrCreate(['sr_id' => $sr->id, 'month' => $month], ['amount' => max(0, $amount)]);
    }

    /** @return array{target: float, sales: float, orders: int, visits: int, ordered: int, pct: ?int, strike: ?int} */
    public function progress(int $srId, ?string $m = null): array
    {
        [$from, $to, $key] = self::month($m);
        $orders = Order::withoutGlobalScope('branch')->where('source', Order::SOURCE_FIELD)->where('created_by', $srId)
            ->whereBetween('created_at', [$from, $to])->whereNotIn('status', [Order::CANCELLED, Order::RETURNED]);
        $sales = (float) (clone $orders)->sum('subtotal');
        $visits = SrVisit::where('sr_id', $srId)->whereBetween('visited_at', [$from, $to]);
        $v = (clone $visits)->count();
        $ordered = (clone $visits)->where('result', 'ordered')->count();
        $target = (float) SrTarget::where('sr_id', $srId)->where('month', $key)->value('amount');

        return ['target' => $target, 'sales' => $sales, 'orders' => (clone $orders)->count(), 'visits' => $v, 'ordered' => $ordered,
            'pct' => $target > 0 ? (int) round($sales / $target * 100) : null, 'strike' => $v ? (int) round($ordered / $v * 100) : null];
    }
}
