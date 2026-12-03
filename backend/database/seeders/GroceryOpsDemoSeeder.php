<?php

namespace Database\Seeders;

use App\Models\DemoRecord;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\PosCashMovement;
use App\Models\PosSession;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Hrm\HrService;
use App\Services\Inventory\PurchaseService;
use App\Services\Inventory\StockService;
use App\Services\Pos\PosService;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * মুদি দোকানের "ভেতরের কাজের" ডেমো (মালিক 2026-12-04: "সব ডেমো দিয়ে করেন"):
 * ম্যানেজার, ২ শেয়ারহোল্ডার, সাপ্লায়ার, পারচেজ (ব্যাচ + মেয়াদ), সাপ্লায়ারকে টাকা, খরচ, কর্মচারী, হাজিরা,
 * নষ্ট মাল / ওজন কমা, ড্রয়ারের ক্যাশ, পাল্লার সেটিং।
 *
 * সব আসল সার্ভিস দিয়ে হয় (স্টক, কেনা দাম, হিসাব মেলে), সব `demo_records`-এ → `demo:purge` মুছে দেয়।
 * GroceryDemoSeeder-এর পরে চালাতে হয়: `php artisan db:seed --class=GroceryOpsDemoSeeder --force`
 * আবার চালালে কিছু করে না (ডেমো সাপ্লায়ার থাকলে থামে)।
 */
class GroceryOpsDemoSeeder extends Seeder
{
    /** টেস্টে ছোট রাখতে */
    public static float $scale = 1.0;

    private const SUPPLIERS = [
        ['Karim Rice Agency', 'Abdul Karim', 'Moulvibazar, Dhaka'],
        ['Fresh Field Vegetables', 'Nurul Islam', 'Kawran Bazar, Dhaka'],
        ['Meghna Oil & Spices', 'Shafiq Ahmed', 'Chawkbazar, Chattogram'],
        ['Padma Dairy Supply', 'Rina Akter', 'Savar, Dhaka'],
        ['City Wholesale Traders', 'Jahid Hasan', 'Babubazar, Dhaka'],
    ];

    /** ক্যাটাগরির নাম (ইংরেজি অংশ) => মেয়াদ কত দিনের */
    private const SHELF_LIFE = ['Dairy' => 25, 'Bakery' => 12, 'Egg' => 20, 'Snack' => 120, 'Beverage' => 180, 'Personal' => 540, 'Household' => 540];

    private function n(int $v): int
    {
        return max(1, (int) round($v * static::$scale));
    }

    public function run(): void
    {
        if (Supplier::whereIn('id', DemoRecord::idsOf(Supplier::class))->exists()) {
            $this->command?->warn('Grocery ops demo already exists. Run demo:purge first to recreate.');

            return;
        }
        $products = Product::whereIn('id', DemoRecord::idsOf(Product::class))->with('category.parent')->get();
        if ($products->isEmpty()) {
            $this->command?->warn('Run GroceryDemoSeeder first (no demo products).');

            return;
        }
        mt_srand(4242);
        $admin = User::role(User::ROLE_SUPER_ADMIN)->first();

        // সব একসাথে: মাঝপথে ভুল হলে কিছুই থাকে না
        DB::transaction(function () use ($products, $admin) {
            $this->people();
            $this->purchases($products, $admin);
            $this->expenses($admin);
            $this->losses($products, $admin);
            $this->drawer();
            $this->hr();
        });

        // পাল্লার লেবেল পড়া চালু (ডিফল্ট: 2 দিয়ে শুরু, ৫ ঘরের কোড, ওজন)
        app(SettingsRepository::class)->set(PosService::SCALE_ON, '1');
        $this->command?->info('Grocery ops demo ready: suppliers, purchases, expenses, staff, attendance, losses.');
    }

    /** ডেমো স্টাফ: লগইন বন্ধ (Staff মেনু থেকে চালু করে পাসওয়ার্ড দেয়া যায়) */
    private function people(): void
    {
        foreach ([
            ['Demo Manager Sumon', 'demo.manager@example.com', User::ROLE_MANAGER],
            ['Demo Shareholder Hasan', 'demo.shareholder1@example.com', User::ROLE_SHAREHOLDER],
            ['Demo Shareholder Nadia', 'demo.shareholder2@example.com', User::ROLE_SHAREHOLDER],
            ['Demo Cashier Mitu', 'demo.cashier2@example.com', User::ROLE_CASHIER],
        ] as [$name, $email, $role]) {
            if (User::where('email', $email)->exists()) {
                continue;
            }
            $u = User::create(['name' => $name, 'email' => $email, 'password' => Hash::make(Str::random(40)), 'type' => User::TYPE_ADMIN, 'is_active' => false]);
            $u->assignRole($role);
            DemoRecord::tag($u);
        }
    }

    private function shelfLife(Product $p): ?int
    {
        $cat = (string) ($p->category?->parent?->getTranslation('name', 'en', false) ?: $p->category?->getTranslation('name', 'en', false));
        foreach (self::SHELF_LIFE as $k => $days) {
            if (stripos($cat, $k) !== false) {
                return $days;
            }
        }

        return null;
    }

    private function purchases($products, ?User $admin): void
    {
        $suppliers = collect(self::SUPPLIERS)->map(function ($s, $i) {
            $sup = Supplier::create(['name' => $s[0], 'contact_person' => $s[1], 'phone' => '0170000010'.$i, 'address' => $s[2], 'is_active' => true]);
            DemoRecord::tag($sup);

            return $sup;
        });
        $svc = app(PurchaseService::class);
        $wh = app(StockService::class)->defaultWarehouse()->id;
        $count = $this->n(14);

        for ($i = 0; $i < $count; $i++) {
            $date = CarbonImmutable::now()->subDays((int) round(56 - $i * 56 / max(1, $count)))->setTime(10, mt_rand(0, 59));
            $sup = $suppliers[$i % $suppliers->count()];
            $p = Purchase::create(['purchase_no' => Purchase::nextNumber(), 'supplier_id' => $sup->id, 'warehouse_id' => $wh, 'purchase_date' => $date->toDateString(),
                'status' => Purchase::ORDERED, 'other_cost' => mt_rand(0, 3) * 100, 'paid' => 0, 'note' => 'Demo purchase', 'created_by' => $admin?->id]);
            DemoRecord::tag($p);

            // দাম একটু ওঠানামা করে (কেনা দামের রিপোর্টের জন্য)
            $drift = 0.94 + $i * 0.12 / max(1, $count);
            foreach ($products->random(min($products->count(), mt_rand(5, 10))) as $prod) {
                $qty = $prod->isWeighed() ? (float) mt_rand(10, 40) : (float) mt_rand(12, 48);
                $cost = round(max(1, (float) ($prod->cost_price ?: $prod->price * 0.8)) * $drift * (mt_rand(97, 103) / 100), 2);
                $life = $this->shelfLife($prod);
                PurchaseItem::create(['purchase_id' => $p->id, 'product_id' => $prod->id, 'description' => $prod->getTranslation('name', 'en', false) ?: $prod->sku, 'qty' => $qty, 'unit_cost' => $cost, 'line_total' => round($qty * $cost, 2),
                    'batch_no' => $life ? 'B'.$date->format('ymd').'-'.$prod->id : null,
                    'expiry_date' => $life ? $date->addDays($life)->toDateString() : null]);
            }
            $svc->recalc($p);
            $svc->receive($p, $admin);
            $p->forceFill(['received_at' => $date, 'created_at' => $date, 'updated_at' => $date])->saveQuietly();
            StockMovement::where('reference_type', $p->getMorphClass())->where('reference_id', $p->id)->update(['created_at' => $date]);
            \App\Models\ProductBatch::where('purchase_id', $p->id)->update(['created_at' => $date, 'updated_at' => $date]);

            // কিছু পুরো, কিছু আংশিক, কিছু বাকি
            $pay = [1.0, 0.5, 1.0, 0.0][$i % 4] * (float) $p->fresh()->total;
            if ($pay > 0) {
                DemoRecord::tag($svc->pay($p, round($pay, 2), null, 'Demo', $admin, $date->toDateString()));
            }
        }
    }

    private function expenses(?User $admin): void
    {
        $cats = ExpenseCategory::where('is_active', true)->get()->keyBy(fn ($c) => strtolower($c->name));
        $pick = fn (string $like) => $cats->first(fn ($c, $k) => str_contains($k, $like)) ?? $cats->first();
        if ($cats->isEmpty()) {
            return;
        }
        $month = CarbonImmutable::now()->startOfMonth();
        $rows = [];
        foreach ([$month->subMonth(), $month] as $m) {
            $rows[] = [$m->addDays(1), 'rent', 18000, 'bank', 'Shop rent'];
            $rows[] = [$m->addDays(4), 'util', 3200, 'cash', 'Electricity bill'];
            $rows[] = [$m->addDays(6), 'util', 1000, 'cash', 'Internet'];
        }
        for ($d = $this->n(30); $d >= 1; $d -= 3) {
            $rows[] = [CarbonImmutable::now()->subDays($d), 'courier', mt_rand(3, 9) * 50, 'cash', 'Van fare (market)'];
        }
        for ($d = $this->n(28); $d >= 1; $d -= 7) {
            $rows[] = [CarbonImmutable::now()->subDays($d), 'packag', mt_rand(4, 8) * 100, 'cash', 'Poly bags & packets'];
        }
        foreach ($rows as [$date, $cat, $amount, $method, $note]) {
            if ($date->isFuture()) {
                continue;
            }
            $e = Expense::create(['expense_category_id' => $pick($cat)->id, 'expense_date' => $date->toDateString(), 'amount' => $amount, 'method' => $method,
                'note' => $note.' (demo)', 'created_by' => $admin?->id]);
            DemoRecord::tag($e);
        }
    }

    /** নষ্ট মাল আর ওজনে কমা (খোলা চাল/সবজি শুকিয়ে কমে) */
    private function losses($products, ?User $admin): void
    {
        $stock = app(StockService::class);
        $wh = $stock->defaultWarehouse()->id;
        $weighed = $products->filter(fn ($p) => $p->isWeighed());
        $items = $weighed->random(min($weighed->count(), $this->n(6)))->map(fn ($p) => [$p, 'count', 'Weight loss at stock count'])
            ->merge($products->random(min($products->count(), $this->n(5)))->map(fn ($p) => [$p, 'damage', 'Damaged / rotten']));
        foreach ($items->values() as $i => [$p, $type, $note]) {
            $have = $stock->qtyIn($wh, $p->id);
            $lose = $p->isWeighed() ? round(min($have, mt_rand(2, 15) / 10), 3) : (float) min($have, mt_rand(1, 3));
            if ($lose <= 0) {
                continue;
            }
            $m = $stock->adjust($p->id, null, $wh, -$lose, $note.' (demo)', $type);
            $m?->forceFill(['created_at' => CarbonImmutable::now()->subDays(2 + $i * 2)])->saveQuietly();
        }
    }

    /** শিফটের মাঝে ড্রয়ারে খুচরা আনা / ব্যাংকে জমা */
    private function drawer(): void
    {
        $sessions = PosSession::whereIn('id', DemoRecord::idsOf(PosSession::class))->whereNotNull('closed_at')->orderBy('id')->get();
        foreach ($sessions as $i => $s) {
            if ($i % 3 !== 0) {
                continue;
            }
            foreach ([['in', 1000, 'Change from bank'], ['out', 5000, 'Bank deposit']] as [$type, $amount, $why]) {
                $m = PosCashMovement::create(['pos_session_id' => $s->id, 'type' => $type, 'amount' => $amount, 'reason' => $why.' (demo)', 'user_id' => $s->user_id]);
                $m->forceFill(['created_at' => $s->opened_at->addHours($type === 'in' ? 1 : 8), 'updated_at' => $s->opened_at])->saveQuietly();
                DemoRecord::tag($m);
            }
            // শিফটের প্রত্যাশিত ক্যাশ নতুন করে
            $sum = app(PosService::class)->summary($s);
            $s->forceFill(['expected_cash' => $sum['expected'], 'difference' => round((float) $s->closing_cash - $sum['expected'], 2)])->saveQuietly();
        }
    }

    private function hr(): void
    {
        if (! Modules::enabled('hrm')) {
            return;
        }
        $dept = Department::firstOrCreate(['name' => 'Shop floor'], ['is_active' => true]);
        $people = [
            ['Demo Cashier Rafi', 'Cashier', 12000, 'demo.cashier@example.com'],
            ['Demo Cashier Mitu', 'Cashier', 12000, 'demo.cashier2@example.com'],
            ['Demo Manager Sumon', 'Shop manager', 22000, 'demo.manager@example.com'],
            ['Demo Helper Babul', 'Store helper', 9000, null],
            ['Demo Rider Jamal', 'Delivery rider', 10000, null],
        ];
        $hr = app(HrService::class);
        $statuses = array_merge(array_fill(0, 16, 'present'), ['late', 'late', 'half_day', 'absent']);
        foreach ($people as $i => [$name, $title, $salary, $email]) {
            $des = Designation::firstOrCreate(['name' => $title, 'department_id' => $dept->id]);
            $e = Employee::create(['employee_code' => 'DEMO-'.str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT), 'name' => $name, 'phone' => '0170000020'.$i,
                'department_id' => $dept->id, 'designation_id' => $des->id, 'user_id' => $email ? User::where('email', $email)->value('id') : null,
                'joining_date' => now()->subMonths(6)->toDateString(), 'employment_type' => 'full_time', 'status' => 'active', 'basic_salary' => $salary, 'salary_method' => 'cash']);
            DemoRecord::tag($e);
            foreach ($hr->workingDates(now()->subDays($this->n(30)), now()->subDay()) as $date) {
                $st = $statuses[mt_rand(0, count($statuses) - 1)];
                $in = $st === 'late' ? '10:'.str_pad((string) mt_rand(10, 45), 2, '0', STR_PAD_LEFT) : '09:'.str_pad((string) mt_rand(0, 9), 2, '0', STR_PAD_LEFT);
                $hr->mark($e, is_string($date) ? $date : $date->toDateString(), $st, $st === 'absent' ? null : $in, $st === 'absent' ? null : ($st === 'half_day' ? '14:00' : '21:00'), 'Demo', 'import');
            }
        }
    }
}
