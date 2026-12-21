<?php

namespace App\Services\Sales;

use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Order\CheckoutException;
use App\Services\Pos\PosService;
use App\Services\Settings\SettingsRepository;
use App\Support\Branches;
use App\Support\Modules;
use App\Support\Phone;

/**
 * দোকানের বিক্রি — Sales পেজ (মডিউল store_sales, v1.35.0)।
 * অনলাইন অর্ডার (Website/Landing/Facebook/WhatsApp/Phone/Admin/SR) থাকে Orders পেজে;
 * দোকানে হাতে হাতে বিক্রি (Sales + POS) থাকে Sales পেজে। সব একই `orders` টেবিলে, source = store / pos।
 * বিক্রির মূল কাজ PosService::sell() — দাম, স্টক, সিরিয়াল, বাকি, হিসাব POS-এর মতোই।
 */
class StoreSales
{
    /** ইনভয়েস নম্বরের শুরু (Settings → Sales) */
    public const PREFIX = 'sales.number_prefix';

    public const DEFAULT_PREFIX = 'INV';

    public function __construct(private PosService $pos, private SettingsRepository $settings) {}

    public static function on(): bool
    {
        return Modules::enabled('store_sales');
    }

    public static function prefix(): string
    {
        $p = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) app(SettingsRepository::class)->get(self::PREFIX)));

        return $p !== '' ? substr($p, 0, 6) : self::DEFAULT_PREFIX;
    }

    /**
     * আলাদা ক্রমিক ইনভয়েস নম্বর: INV-00001 (Multi-branch-এ শাখার কোডসহ: INV-MRP-00001, প্রতিটা শাখার আলাদা ক্রম)।
     * বিক্রির transaction-এর ভেতরে ডাকতে হবে।
     */
    public static function nextInvoiceNo(?int $branchId): string
    {
        $code = '';
        if (Branches::enabled()) {
            $b = \App\Models\Branch::find($branchId ?? Branches::currentId());
            $code = $b && ! $b->is_head_office ? $b->code.'-' : '';
        }
        $prefix = self::prefix().'-'.$code;
        $max = Order::withTrashed()->withoutGlobalScope('branch')->where('source', Order::SOURCE_STORE)
            ->where('order_no', 'like', $prefix.'%')->lockForUpdate()->pluck('order_no')
            ->map(fn ($no) => preg_match('/^\d+$/', $n = substr((string) $no, strlen($prefix))) ? (int) $n : 0)->max() ?? 0;

        return $prefix.str_pad((string) ($max + 1), 5, '0', STR_PAD_LEFT);
    }

    /** ফোন নম্বর দিয়ে কাস্টমার: আছে কি না, থাকলে নাম/ঠিকানা/ইমেইল, বাকি, ডিলার কি না */
    public function lookup(?string $phone): ?array
    {
        $phone = Phone::normalize((string) $phone);
        if (! $phone || $phone === PosService::WALK_IN_PHONE) {
            return null;
        }
        $c = Customer::where('phone', $phone)->first();
        if (! $c) {
            return ['found' => false, 'phone' => $phone];
        }

        return [
            'found' => true, 'phone' => $phone, 'id' => $c->id, 'name' => $c->name, 'address' => $c->address, 'email' => $c->email,
            'blocked' => (bool) $c->is_blocked, 'due' => PosService::customerDue($c), 'total_spent' => (float) $c->total_spent,
            'orders' => (int) $c->total_orders, 'dealer' => \App\Services\Wholesale\Wholesale::dealerByPhone($phone) !== null,
            'group' => $c->customer_group_id ? \App\Models\CustomerGroup::whereKey($c->customer_group_id)->value('name') : null,
        ];
    }

    /** কোন দোকান/গুদাম থেকে বিক্রি করা যায় (Multi-branch-এ নিজের শাখার) */
    public static function warehouses(?User $u): array
    {
        $q = Warehouse::query()->where('is_active', true)->orderByDesc('is_default')->orderBy('name');
        if (Branches::enabled() && ($ids = Branches::allowedIds($u)) !== null) {
            $q->withoutGlobalScope('branch')->whereIn('branch_id', $ids);
        }

        $list = $q->pluck('name', 'id')->all();
        if (! $list && ! Branches::enabled()) {
            $w = app(\App\Services\Inventory\StockService::class)->defaultWarehouse(); // প্রথমবার: মূল গুদাম তৈরি

            return [$w->id => $w->name];
        }

        return $list;
    }

    public static function defaultWarehouse(?User $u): ?int
    {
        return array_key_first(self::warehouses($u));
    }

    public function quote(int $warehouseId, array $items, float $discount, ?string $phone, ?User $by, ?int $groupId = null): array
    {
        return $this->pos->quoteAt($warehouseId, $items, $discount, null, Phone::normalize((string) $phone) ?: null, by: $by, limitAbility: 'sales', groupId: $groupId);
    }

    /**
     * @param  array{phone:string, name:string, address?:?string, email?:?string, warehouse_id:int, items:array, discount?:float,
     *               payments:array, note?:?string}  $data
     */
    public function create(array $data, User $by): Order
    {
        if (! self::on()) {
            throw new CheckoutException('sales', 'Sales is turned off.');
        }
        if (trim((string) ($data['name'] ?? '')) === '') {
            throw new CheckoutException('name', 'Enter the customer\'s name.');
        }
        $whId = (int) ($data['warehouse_id'] ?? 0);
        if (! array_key_exists($whId, self::warehouses($by))) {
            throw new CheckoutException('warehouse_id', 'Choose the shop / warehouse you sell from.');
        }
        $branchId = Warehouse::withoutGlobalScope('branch')->whereKey($whId)->value('branch_id');

        return $this->pos->sell([
            'source' => Order::SOURCE_STORE,
            'warehouse_id' => $whId,
            'branch_id' => $branchId,
            'label' => 'Sale (invoice)',
            'order_no' => fn () => self::nextInvoiceNo($branchId),
            'customer_required' => true,
            'ability' => 'sales',
        ], $data, $by);
    }
}
