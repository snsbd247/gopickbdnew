<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Multi-branch মডিউলের মূল নিয়ম (plan.md §১৪.ছ, v1.19.0)।
 *
 * - **ট্যাগ:** নতুন অর্ডার/খরচ/POS/হিসাব/কর্মী নিজে থেকে শাখা পায় ({@see currentId()}); মডিউল বন্ধ থাকলে সব Head office-এ।
 * - **ফিল্টার:** অ্যাডমিনে লগইন করা স্টাফ শুধু নিজের শাখা(গুলো) দেখে ({@see filterIds()}); "All branches" পার্মিশন থাকলে
 *   সব, অথবা উপরের "শাখা বাছাই" থেকে একটা। কাস্টমার, API, queue job, console — কোনো ফিল্টার নয়।
 * - **স্টক:** প্রতিটা শাখা শুধু নিজের গুদাম থেকে বেচে; অনলাইন অর্ডার শুধু Online গুদাম (ডিফল্ট গুদাম) থেকে।
 */
class Branches
{
    public const SESSION = 'branch_id';

    /** রিকোয়েস্ট/টেস্ট-ভিত্তিক ক্যাশ (নতুন app = খালি) */
    private static function ctx(): \ArrayObject
    {
        $app = app();
        if (! $app->bound('branches.ctx')) {
            $app->instance('branches.ctx', new \ArrayObject);
        }

        return $app->make('branches.ctx');
    }

    public static function flush(): void
    {
        self::ctx()->exchangeArray([]);
    }

    public static function enabled(): bool
    {
        return Modules::enabled('branches');
    }

    public static function headOffice(): Branch
    {
        $c = self::ctx();
        if (! isset($c['ho']) || ! $c['ho']->exists) {
            $c['ho'] = Branch::where('is_head_office', true)->orderBy('id')->first()
                ?? Branch::create(['name' => 'Head office', 'code' => 'HO', 'is_head_office' => true]);
        }

        return $c['ho'];
    }

    public static function headOfficeId(): int
    {
        return self::headOffice()->id;
    }

    public static function canSeeAll(?User $u): bool
    {
        if (! $u) {
            return false;
        }
        try {
            return $u->isSuperAdmin() || Permissions::allows($u, 'all_branches');
        } catch (\Spatie\Permission\Exceptions\PermissionDoesNotExist) {
            return false;
        }
    }

    /** স্টাফের নিজের শাখা (চালু); কিছু না থাকলে Head office */
    public static function assignedIds(User $u): array
    {
        $c = self::ctx();
        $key = 'u'.$u->id;
        if (! isset($c[$key])) {
            $ids = DB::table('branch_user')->join('branches', 'branches.id', '=', 'branch_user.branch_id')
                ->where('branch_user.user_id', $u->id)->where('branches.is_active', true)
                ->orderByDesc('branches.is_head_office')->orderBy('branches.sort')->orderBy('branches.name')
                ->pluck('branches.id')->map(fn ($v) => (int) $v)->all();
            $c[$key] = $ids ?: [self::headOfficeId()];
        }

        return $c[$key];
    }

    /** null = সব শাখা দেখতে পারে */
    public static function allowedIds(?User $u): ?array
    {
        if (! $u) {
            return null;
        }
        // শাখার কম্পিউটারে (অফলাইন সিংক) সবাই শুধু এই শাখা
        if ($local = \App\Sync\Node::branchId()) {
            return [$local];
        }

        return self::canSeeAll($u) ? null : self::assignedIds($u);
    }

    /** অ্যাডমিনের লগইন করা স্টাফ (কাস্টমার/ভেন্ডর নয়) */
    private static function staff(): ?User
    {
        $u = auth()->guard('web')->user();

        return $u instanceof User && $u->isAdmin() ? $u : null;
    }

    /** উপরের "শাখা বাছাই" থেকে বাছা শাখা (অনুমতি থাকলে) */
    public static function selectedId(): ?int
    {
        $u = self::staff();
        if (! $u || ! self::enabled() || ! app()->bound('session')) {
            return null;
        }
        $id = (int) session(self::SESSION, 0);
        if ($id <= 0) {
            return null;
        }
        $allowed = self::allowedIds($u);

        return ($allowed === null ? Branch::whereKey($id)->where('is_active', true)->exists() : in_array($id, $allowed, true)) ? $id : null;
    }

    /** কোন শাখাগুলোর ডেটা দেখাবে — null = কোনো ফিল্টার নয় */
    public static function filterIds(): ?array
    {
        if (self::ctx()['bypass'] ?? 0) {
            return null;
        }
        $u = self::staff();
        if (! $u || ! self::enabled()) {
            return null;
        }
        if ($sel = self::selectedId()) {
            return [$sel];
        }

        return self::allowedIds($u);
    }

    /** ফিল্টার ছাড়া চালানো (নম্বর বানানো, ফ্রড হিস্ট্রি, সব শাখার স্টক) */
    public static function withoutFilter(callable $fn): mixed
    {
        $c = self::ctx();
        $c['bypass'] = ($c['bypass'] ?? 0) + 1;
        try {
            return $fn();
        } finally {
            $c['bypass']--;
        }
    }

    /** নতুন রেকর্ড কোন শাখায় — বাছা শাখা → স্টাফের প্রথম শাখা → Head office */
    public static function currentId(): int
    {
        if ($local = \App\Sync\Node::branchId()) {
            return $local;
        }
        if (! self::enabled()) {
            return self::headOfficeId();
        }
        if ($sel = self::selectedId()) {
            return $sel;
        }
        $u = self::staff();

        return $u ? self::assignedIds($u)[0] : self::headOfficeId();
    }

    /** কাঁচা query-তে (রিপোর্ট) একই ফিল্টার */
    public static function apply($query, string $column)
    {
        $ids = self::filterIds();

        return $ids === null ? $query : $query->whereIn($column, $ids);
    }

    /** অর্ডারের সাথে যুক্ত টেবিল (পেমেন্ট...) — অর্ডারের শাখা দিয়ে ফিল্টার */
    public static function applyOrders($query, string $orderIdColumn)
    {
        $ids = self::filterIds();

        return $ids === null ? $query : $query->whereIn($orderIdColumn, DB::table('orders')->select('id')->whereIn('branch_id', $ids));
    }

    /**
     * অ্যাডমিন রিসোর্সের Eloquent query: অর্ডারের শাখা দিয়ে ফিল্টার (রিটার্ন, শিপমেন্ট, পেমেন্ট, চেক, ওয়ারেন্টি)।
     * $keepWithoutOrder: অর্ডার ছাড়া রেকর্ডও দেখায় (যেমন বাইরের কেনা পিসের ওয়ারেন্টি ক্লেইম)।
     */
    public static function scopeByOrder($query, bool $keepWithoutOrder = false)
    {
        $ids = self::filterIds();
        if ($ids === null) {
            return $query;
        }
        $col = $query->qualifyColumn('order_id');
        $orders = DB::table('orders')->select('id')->whereIn('branch_id', $ids);

        return $query->where(fn ($q) => $keepWithoutOrder ? $q->whereIn($col, $orders)->orWhereNull($col) : $q->whereIn($col, $orders));
    }

    /** অ্যাডমিন রিসোর্সের Eloquent query: গুদামের শাখা দিয়ে ফিল্টার (নষ্ট মাল) */
    public static function scopeByWarehouse($query, string $column = 'warehouse_id')
    {
        $wh = self::filterWarehouseIds();

        return $wh === null ? $query : $query->whereIn($query->qualifyColumn($column), $wh ?: [0]);
    }

    /** শাখার গুদাম */
    public static function warehouseIds(int $branchId): array
    {
        return Warehouse::withoutGlobalScope('branch')->where('branch_id', $branchId)->pluck('id')->all();
    }

    /** অনলাইনের অর্ডারের গুদাম = ডিফল্ট গুদাম ("Online গুদাম") */
    public static function onlineWarehouse(): Warehouse
    {
        return self::withoutFilter(fn () => app(\App\Services\Inventory\StockService::class)->defaultWarehouse());
    }

    /** অনলাইন থেকে আসা অর্ডার (স্টক যায় Online গুদাম থেকে) */
    public const ONLINE_SOURCES = [\App\Models\Order::SOURCE_WEBSITE, \App\Models\Order::SOURCE_LANDING, \App\Models\Order::SOURCE_SUBSCRIPTION];

    /**
     * কোন গুদামের স্টক দেখে বিক্রি — null = মোট স্টক (মডিউল বন্ধ)।
     * অনলাইন → শুধু Online গুদাম; অন্য অর্ডার → শাখার গুদামগুলো।
     */
    public static function stockWarehouses(string $source, ?int $branchId = null): ?array
    {
        if (! self::enabled()) {
            return null;
        }
        if (in_array($source, self::ONLINE_SOURCES, true)) {
            return [self::onlineWarehouse()->id];
        }

        return self::warehouseIds($branchId ?? self::currentId()) ?: [0];
    }

    /**
     * ওয়েবসাইটে দেখানোর স্টক: শুধু Online গুদামের (মডিউল চালু থাকলে) — null = মোট স্টক দেখাও।
     * $hasVariants জানা থাকলে দিলে তালিকার প্রতিটা পণ্যে আলাদা query লাগে না।
     */
    public static function onlineStock(int $productId, ?int $variantId = null, ?bool $hasVariants = null): ?float
    {
        if (! self::enabled()) {
            return null;
        }
        $c = self::ctx();
        if (! isset($c['online_stock'])) {
            $c['online_stock'] = \App\Models\WarehouseStock::where('warehouse_id', self::onlineWarehouse()->id)
                ->get(['product_id', 'vkey', 'qty'])->mapWithKeys(fn ($r) => [$r->product_id.':'.$r->vkey => (float) $r->qty])->all();
        }
        $map = $c['online_stock'];
        if ($variantId === null && ($hasVariants ?? \App\Models\Product::withTrashed()->whereKey($productId)->value('has_variants'))) {
            $sum = 0.0;
            foreach ($map as $k => $q) {
                if (str_starts_with($k, $productId.':') && $k !== $productId.':0') {
                    $sum += max(0, $q);
                }
            }

            return Qty::of($sum);
        }

        return Qty::of(max(0, $map[$productId.':'.($variantId ?? 0)] ?? 0));
    }

    /**
     * অন্য শাখায় কত আছে (শুধু দেখা): [product_id => "MRP 5 · DHN 2"]
     *
     * @param  array<int>  $productIds
     */
    public static function otherStock(array $productIds, int $exceptBranchId): array
    {
        if (! self::enabled() || ! $productIds) {
            return [];
        }

        return DB::table('warehouse_stocks as s')->join('warehouses as w', 'w.id', '=', 's.warehouse_id')->join('branches as b', 'b.id', '=', 'w.branch_id')
            ->whereIn('s.product_id', $productIds)->where('w.branch_id', '!=', $exceptBranchId)->where('b.is_active', true)->where('s.qty', '>', 0)
            ->groupBy('s.product_id', 'b.code', 'b.sort')->orderBy('b.sort')->orderBy('b.code')
            ->selectRaw('s.product_id, b.code, sum(s.qty) q')->get()
            ->groupBy('product_id')->map(fn ($rows) => $rows->map(fn ($r) => $r->code.' '.Qty::fmt((float) $r->q))->implode(' · '))->all();
    }

    /** গুদাম-ভিত্তিক মডেলের (স্টক নড়াচড়া, গণনা...) ফিল্টারের গুদাম */
    public static function filterWarehouseIds(): ?array
    {
        $ids = self::filterIds();

        return $ids === null ? null : Warehouse::withoutGlobalScope('branch')->whereIn('branch_id', $ids)->pluck('id')->all();
    }

    /** হিসাবের এন্ট্রি বা অন্য রেকর্ড কোন শাখার — উৎস থেকে */
    public static function of(?Model $m): ?int
    {
        if (! $m) {
            return null;
        }
        if (isset($m->branch_id) && $m->branch_id) {
            return (int) $m->branch_id;
        }
        foreach (['order', 'session', 'warehouse', 'purchase', 'employee'] as $rel) {
            if (method_exists($m, $rel)) {
                $parent = $m->{$rel};
                if ($parent instanceof Model && ($id = self::of($parent))) {
                    return $id;
                }
            }
        }

        return null;
    }

    /** উপরের "শাখা বাছাই"-এর তালিকা: [id => নাম]; একটাই হলে খালি (বাছাই দেখায় না) */
    public static function switcherOptions(?User $u): array
    {
        if (! $u || ! self::enabled()) {
            return [];
        }
        $allowed = self::allowedIds($u);
        $q = Branch::where('is_active', true)->orderByDesc('is_head_office')->orderBy('sort')->orderBy('name');
        $opts = ($allowed === null ? $q : $q->whereIn('id', $allowed))->pluck('name', 'id')->all();

        return ($allowed === null || count($opts) > 1) ? $opts : [];
    }
}
