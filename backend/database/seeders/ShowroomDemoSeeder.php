<?php

namespace Database\Seeders;

use App\Filament\Resources\BranchResource;
use App\Models\BomItem;
use App\Models\Cheque;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\DemoRecord;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Holiday;
use App\Models\LandingPage;
use App\Models\LeaveType;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PosSession;
use App\Models\PosTerminal;
use App\Models\Product;
use App\Models\ProductGroupPrice;
use App\Models\ProductSerial;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Shipment;
use App\Models\SrRoute;
use App\Models\StockCount;
use App\Models\StockTransfer;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\ChartOfAccounts;
use App\Services\Accounting\Ledger;
use App\Services\Courier\CourierManager;
use App\Services\Due\DueBook;
use App\Services\FieldSales\FieldSales;
use App\Services\GiftCard\GiftCards;
use App\Services\Helpdesk\Helpdesk;
use App\Services\Hrm\HrService;
use App\Services\Hrm\PayrollService;
use App\Services\Inventory\PurchaseReturnService;
use App\Services\Inventory\PurchaseService;
use App\Services\Inventory\StockService;
use App\Services\Marketplace\VendorService;
use App\Services\Order\OrderService;
use App\Services\Order\OrderStatusService;
use App\Services\Payments\CustomerPayments;
use App\Services\Payments\SupplierPayments;
use App\Services\Pos\PosService;
use App\Services\Production\Production;
use App\Services\Returns\ReturnService;
use App\Services\Rider\Riders;
use App\Services\Sales\Cheques;
use App\Services\Sales\StoreSales;
use App\Services\Serial\Serials;
use App\Services\Serial\Warranty;
use App\Services\Settings\SettingsRepository;
use App\Services\Subscription\Subscriptions;
use App\Services\Wholesale\Wholesale;
use App\Support\Branches;
use App\Support\Modules;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * কম্পিউটার শোরুমের **২ বছরের পুরো ইতিহাস** — প্রতিটা মডিউলে ডেটা, যাতে সব পেজ আর রিপোর্ট দেখা যায়
 * (মালিক 2026-12-22: "smartpos-এর ফুল ডেমো রিসেট করে প্রতিটা মডিউলে ডেমো… ২ বছরের একটা শোরুমের ডাটা")।
 *
 * ComputerDemoSeeder-এর ক্যাটালগ (১০৮টা পণ্য, ছবি, ব্যানার, কাস্টমার) নিয়ে, স্টক শূন্য থেকে শুরু করে দিন দিন এগোয়
 * (Carbon::setTestNow — তাই প্রতিটা রেকর্ডের তারিখ সেই দিনের)। সব লেনদেন আসল সার্ভিস দিয়ে, তাই স্টক, সিরিয়াল আর হিসাব মেলে:
 * কেনা (সিরিয়ালসহ) ও সাপ্লায়ারকে টাকা, ২ শাখার POS শিফট, New sale (Cash/Credit/Cheque/Card/Bank/Mixed, কাস্টমার গ্রুপ),
 * অনলাইন অর্ডার (ওয়েবসাইট, ফেসবুক, ফোন, ল্যান্ডিং পেজ) → কনফার্ম → কুরিয়ার/রাইডার → ডেলিভারি/রিটার্ন → COD,
 * বাকি আদায় ও কিস্তি, চেক ক্লিয়ার/বাউন্স, রিটার্ন ও ড্যামেজ, ওয়ারেন্টি ক্লেইম, সাপ্লায়ারকে ফেরত, শাখায় ট্রান্সফার, স্টক গণনা,
 * খরচ, কর্মচারী-হাজিরা-ছুটি-অগ্রিম-বেতন, ডিলার, SR-এর ভিজিট আর টার্গেট, ভেন্ডর আর কমিশন, প্যাকেজ বানানো (BOM),
 * গিফট কার্ড, হেল্পডেস্ক, সাবস্ক্রিপশন, প্রি-অর্ডার, VAT, ভিজিটর।
 *
 * - **শুধু নতুন ইনস্টলে** (কোনো আসল অর্ডার থাকলে থামে)। মোছা মানে নতুন করে ইনস্টল — `demo:purge` সব মোছে না।
 * - কোনো SMS/কুরিয়ার/বাইরের API কল হয় না: queue, mail, notification fake, HTTP বন্ধ; কুরিয়ার শুধু "manual"/নিজের রাইডার।
 *
 * চালানো: php artisan db:seed --class=ShowroomDemoSeeder --force   (পুরো ২ বছর ~১০–২০ মিনিট)
 */
class ShowroomDemoSeeder extends ComputerDemoSeeder
{
    /** কত দিনের ইতিহাস (টেস্টে ছোট) */
    public static int $days = 730;

    private const BRANCH = ['Multiplan Branch', 'MPC', 'Shop 512, Multiplan Center, Elephant Road, Dhaka'];

    private const MORE_SUPPLIERS = [
        ['Smart Peripherals Ltd', 'Tanvir Ahmed', 'Kawran Bazar, Dhaka', '000412233-0101'],
        ['Network World BD', 'Mizanur Rahman', 'Motijheel, Dhaka', '000556677-0202'],
    ];

    /** ডিলার (অন্য জেলার কম্পিউটারের দোকান): [দোকান, মালিক, জেলা] */
    private const DEALERS = [
        ['Rajshahi Computer Point', 'Shamim Hossain', 'Shaheb Bazar, Rajshahi'], ['Sylhet Tech Corner', 'Abdul Kadir', 'Zindabazar, Sylhet'],
        ['Khulna IT Zone', 'Mostafa Kamal', 'KDA Avenue, Khulna'], ['Cumilla Computer House', 'Jahangir Alam', 'Kandirpar, Cumilla'],
        ['Bogura Digital', 'Rezaul Karim', 'Satmatha, Bogura'], ['Rangpur PC Mart', 'Firoz Ahmed', 'Jahaj Company Mor, Rangpur'],
    ];

    /** কর্পোরেট ক্রেতা (New sale, ব্যাংক/চেক/বাকিতে) */
    private const CORPORATE = [
        ['Green Valley School', 'Admin office', 'Mohammadpur, Dhaka'], ['Apex Garments Ltd', 'IT department', 'Ashulia, Savar'],
        ['Delta Pharma', 'Procurement', 'Tejgaon I/A, Dhaka'], ['Sunrise Coaching Center', 'Mr. Habib', 'Farmgate, Dhaka'],
        ['Bright Future NGO', 'Accounts', 'Mirpur 2, Dhaka'], ['City Law Chambers', 'Office manager', 'Paltan, Dhaka'],
    ];

    /** SR-এর রুটের দোকান (খুচরা কম্পিউটার/মোবাইলের দোকান) */
    private const OUTLETS = [
        ['Mirpur & Pallabi', ['Mirpur Computer Care', 'Pallabi IT Shop', 'Kazipara Gadget House', 'Shewrapara PC Point', 'Mirpur 10 Mobile & Computer']],
        ['Uttara & Tongi', ['Uttara Laptop Corner', 'Tongi Computer Mart', 'Abdullahpur Cyber Point', 'Azampur Print & Copy', 'House Building IT']],
        ['Old Dhaka', ['Lalbagh Computer', 'Chawkbazar Print Point', 'Sadarghat IT Center', 'Wari Digital Shop']],
        ['Narayanganj', ['Chashara Computer', 'Fatullah Tech', 'Siddhirganj PC House', 'NGanj Print Solution']],
    ];

    private CarbonImmutable $start;

    private CarbonImmutable $realNow;

    private User $admin;

    /** @var array<string, User> */
    private array $u = [];

    /** @var array<string, Warehouse> */
    private array $wh = [];

    /** @var array<string, PosTerminal> */
    private array $tills = [];

    /** @var array<int, array<int, array{string, mixed}>> দিন → [[কাজ, ডেটা]] */
    private array $todo = [];

    private int $day = 0;

    private $products; // Collection<Product>

    private array $pool = [];      // ['name','phone','area','address']

    private array $groups = [];

    private array $dealers = [];

    private array $corporate = [];

    private array $zones = [];

    private array $landings = [];

    private array $warn = [];

    private array $timing = [];

    private array $stash = [];

    private int $poCount = 0;

    // ---------- শুরু ----------
    public function run(): void
    {
        if (Order::query()->exists() && ! DB::table('demo_records')->exists()) {
            throw new RuntimeException('This shop already has orders. The showroom history demo is for a fresh install only.');
        }
        // কোনো বাইরের কল নয়: SMS/WhatsApp/কুরিয়ার/পুশ সব queue job — fake; HTTP বন্ধ
        Queue::fake();
        Bus::fake();
        Mail::fake();
        Notification::fake();
        Http::preventStrayRequests();
        Http::fake(fn () => Http::response('demo: no outside calls', 503));

        if ((int) getenv('DEMO_DAYS') > 0) {
            static::$days = (int) getenv('DEMO_DAYS'); // ছোট করে চালাতে: DEMO_DAYS=60
        }
        $this->realNow = CarbonImmutable::now();
        $this->start = CarbonImmutable::today()->subDays(static::$days);
        $this->at($this->start->setTime(9, 0));
        $this->turnOnModules();
        try {
            parent::run();
        } finally {
            Carbon::setTestNow();
            CarbonImmutable::setTestNow();
        }
        if ($this->warn) {
            $kinds = collect($this->warn)->map(fn ($w) => Str::limit(preg_replace('/[A-Z]{2,4}-\\d[\\d-]*|\\d{3,}/', '#', $w), 110))->countBy()->sortDesc();
            $this->command?->warn(count($this->warn).' small steps skipped:');
            foreach ($kinds->take(25) as $k => $n) {
                $this->command?->line("  {$n} × {$k}");
            }
        }
        foreach (collect($this->stash['sql'] ?? [])->sortByDesc(fn ($v) => $v[1])->take(30) as $k => [$n, $ms]) {
            $this->command?->line(sprintf('  sql %5d× %8.0fms %s', $n, $ms, $k));
        }
        foreach ($this->timing as $k => $t) {
            $this->command?->line(sprintf('  time %-16s %6.1fs', $k, $t));
        }
    }

    private function at(CarbonImmutable $t): void
    {
        Carbon::setTestNow($t);
        CarbonImmutable::setTestNow($t);
    }

    private function turnOnModules(): void
    {
        Modules::save([
            'storefront' => true, 'landing_pages' => true, 'purchases' => true, 'expenses' => true, 'visitors' => true, 'accounting' => true,
            'inventory' => true, 'returns' => true, 'wallet' => true, 'hrm' => true, 'pos' => true, 'branches' => true, 'due_book' => true,
            'vat_mushak' => true, 'production' => true, 'riders' => true, 'wholesale' => true, 'helpdesk' => true, 'preorder' => true,
            'field_sales' => true, 'customer_app' => true, 'serials' => true, 'gift_cards' => true, 'store_sales' => true, 'multivendor' => true,
            'more_couriers' => true, 'more_gateways' => true, 'auto_call' => false, 'loose' => false, 'offline_sync' => false,
        ]);
        Branches::flush();
        $s = app(SettingsRepository::class);
        $s->setMany([
            'tax.vat_enabled' => '1', 'tax.vat_rate' => '5', 'tax.vat_inclusive' => '1', // দাম VAT-সহ (দাম বদলায় না)
            \App\Services\Vat\Mushak::BIN => '004512378-0101',
            Wholesale::DISCOUNT => '6', Wholesale::MIN_ORDER => '10000',
            Riders::FEE => '40',
            FieldSales::FREE_DELIVERY => '1',
        ]);
    }

    // ---------- ComputerDemoSeeder-এর অংশ বদল ----------
    protected function openingStock(int $roll, bool $big): int
    {
        return 0; // স্টক আসে কেনা থেকে
    }

    protected function orders(array $customers, array $products, array $zones, array $staff, array $landings, array $coupons): void
    {
        $this->zones = $zones;
        $this->stash['customers'] = $customers;
        $this->stash['staff'] = $staff;
        $this->stash['coupons'] = $coupons;
    }

    protected function incomplete(array $products, array $landings): void
    {
        $this->stash['incomplete'] = [$products, $landings];
    }

    protected function fraudAndStats(array $customers): void {}

    /** দুটো ল্যান্ডিং পেজ (গেমিং ল্যাপটপ, মেশ রাউটার) */
    protected function landingPages(array $products): array
    {
        $find = fn (string $like) => collect($products)->first(fn ($p) => str_contains($p->getTranslation('name', 'en'), $like));
        $out = [];
        foreach ([
            ['gaming-laptop-offer', 'Lenovo LOQ', 'laptop', 'en', 'Lenovo LOQ Gaming Laptop — RTX 4050', 'Play every new game at high settings. Free setup, 2 years warranty, pay on delivery.', 'Order now'],
            ['mesh-wifi-offer', 'Deco M4', 'router', 'bn', 'পুরো বাসায় ফুল স্পিড WiFi', 'মেশ WiFi — কোনো কোণায় আর নেটওয়ার্ক কাটবে না। পণ্য হাতে পেয়ে টাকা দিন।', 'এখনই অর্ডার করুন'],
        ] as [$slug, $like, $group, $locale, $heading, $sub, $btn]) {
            $p = $find($like);
            if (! $p) {
                continue;
            }
            $price = (int) $p->effectivePrice();
            $bn = $locale === 'bn';
            $lp = LandingPage::create([
                'product_id' => $p->id, 'slug' => $slug, 'title' => $heading, 'locale' => $locale,
                'status' => LandingPage::PUBLISHED, 'published_at' => now(),
                'theme' => ['primary' => '#1d4ed8', 'accent' => '#e11d48'],
                'packages' => [['label' => $bn ? '১টি' : '1 piece', 'note' => $bn ? 'ফ্রি ডেলিভারি' : 'Free delivery', 'qty' => 1, 'price' => $price, 'free_delivery' => true]],
                'seo_title' => $heading, 'seo_description' => $sub,
                'sections' => [
                    ['type' => 'hero', 'data' => ['badge' => $bn ? 'সীমিত অফার' : 'Limited offer', 'heading' => $heading, 'subheading' => $sub, 'image' => $this->pic($group, 2), 'button_text' => $btn]],
                    ['type' => 'features', 'data' => ['title' => $bn ? 'কেন আমাদের থেকে?' : 'Why buy from us?', 'items' => $bn
                        ? ['১০০% অরিজিনাল', 'অফিসিয়াল ওয়ারেন্টি', 'ফ্রি সেটআপ', 'পণ্য হাতে পেয়ে টাকা']
                        : ['100% original, sealed box', 'Official warranty by serial', 'Free Windows & driver setup', 'Cash on delivery']]],
                    ['type' => 'gallery', 'data' => ['title' => $bn ? 'কাছ থেকে দেখুন' : 'Take a closer look', 'images' => [$this->pic($group, 3), $this->pic($group, 4), $this->pic($group, 5)]]],
                    ['type' => 'order_form', 'data' => ['title' => $bn ? 'অর্ডার করতে ফর্মটি পূরণ করুন' : 'Fill in the form to order', 'button_text' => $bn ? 'অর্ডার কনফার্ম করুন' : 'Confirm order']],
                    ['type' => 'faq', 'data' => ['title' => $bn ? 'সাধারণ প্রশ্ন' : 'FAQ', 'items' => [
                        ['q' => $bn ? 'ডেলিভারি কত দিনে?' : 'How long does delivery take?', 'a' => $bn ? 'ঢাকায় ১–২ দিন, বাইরে ২–৪ দিন।' : '1–2 days in Dhaka, 2–4 days outside.'],
                    ]]],
                ],
            ]);
            DemoRecord::tag($lp);
            $out[] = $lp;
        }
        $this->landings = $out;

        return $out;
    }

    // ---------- ২ বছর ----------
    protected function afterSeed(): void
    {
        $this->admin = User::role(User::ROLE_SUPER_ADMIN)->firstOrFail();
        auth()->setUser($this->admin);
        $this->at($this->start->setTime(9, 30));
        $t = microtime(true);
        DB::transaction(fn () => $this->setup());
        $this->timing['SETUP'] = microtime(true) - $t;
        $t = microtime(true);

        $bar = $this->command?->getOutput()->createProgressBar(static::$days + 1);
        for ($this->day = 0; $this->day <= static::$days; $this->day++) {
            $d = $this->start->addDays($this->day);
            DB::transaction(fn () => $this->simulateDay($d));
            $bar?->advance();
        }
        $bar?->finish();
        $this->timing['DAYS'] = microtime(true) - $t;
        $this->command?->newLine();

        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        DB::transaction(fn () => $this->finish());
        auth()->forgetUser();
    }

    private function user(string $name, string $email, string $role, ?string $phone = null): User
    {
        $u = User::create(['name' => $name, 'email' => $email, 'phone' => $phone, 'password' => Hash::make(Str::random(40)), 'type' => User::TYPE_ADMIN, 'is_active' => true]);
        $u->assignRole($role);
        DemoRecord::tag($u);

        return $u;
    }

    private function freshPhone(): string
    {
        static $used = [];
        do {
            $phone = '01'.[3, 4, 5, 6, 7, 8, 9][mt_rand(0, 6)].str_pad((string) mt_rand(0, 99999999), 8, '0', STR_PAD_LEFT);
        } while (isset($used[$phone]) || Customer::where('phone', $phone)->exists());
        $used[$phone] = true;

        return $phone;
    }

    private function setup(): void
    {
        app(ChartOfAccounts::class)->ensure();
        $coa = app(ChartOfAccounts::class);
        // মালিকের মূলধন
        app(Ledger::class)->post($this->start, [
            ['account' => $coa->get('bank'), 'debit' => 6000000], ['account' => $coa->get('cash'), 'debit' => 300000],
            ['account' => $coa->get('capital'), 'credit' => 6300000],
        ], ['narration' => "Owner's capital to start the showroom"]);

        // মানুষ
        $this->u = [
            'manager' => $this->user('Demo Manager Sumon', 'demo.manager@example.com', User::ROLE_MANAGER, '01711000301'),
            'cashier1' => $this->user('Demo Cashier Rafi', 'demo.cashier1@example.com', User::ROLE_CASHIER, '01711000302'),
            'cashier2' => $this->user('Demo Cashier Mitu', 'demo.cashier2@example.com', User::ROLE_CASHIER, '01711000303'),
            'cashier3' => $this->user('Demo Cashier Nayeem', 'demo.cashier3@example.com', User::ROLE_CASHIER, '01711000304'),
            'sr1' => $this->user('Demo SR Sohel', 'demo.sr1@example.com', User::ROLE_SR, '01711000305'),
            'sr2' => $this->user('Demo SR Liton', 'demo.sr2@example.com', User::ROLE_SR, '01711000306'),
            'rider1' => $this->user('Demo Rider Jamal', 'demo.rider1@example.com', User::ROLE_RIDER, '01711000307'),
            'rider2' => $this->user('Demo Rider Babu', 'demo.rider2@example.com', User::ROLE_RIDER, '01711000308'),
            'holder' => $this->user('Demo Shareholder Hasan', 'demo.shareholder@example.com', User::ROLE_SHAREHOLDER),
        ];
        foreach ($this->stash['staff'] as $i => $s) {
            $s->update(['is_active' => true]);
            $this->u['staff'.($i + 1)] = $s;
        }

        // শাখা: হেড অফিস (শোরুম + অনলাইন গুদাম) আর মাল্টিপ্ল্যান শাখা
        $stock = app(StockService::class);
        $this->wh['main'] = $stock->defaultWarehouse();
        $ho = Branches::headOffice();
        $ho->update(['name' => 'Elephant Road (Head office)', 'address' => 'Elephant Road, Dhaka']);
        [$bn, $bc, $ba] = self::BRANCH;
        $branch = BranchResource::saveWith(null, ['name' => $bn, 'code' => $bc, 'address' => $ba, 'phone' => '01711000399', 'staff' => [$this->u['cashier3']->id]]);
        $this->wh['branch'] = Warehouse::withoutGlobalScope('branch')->where('branch_id', $branch->id)->firstOrFail();
        foreach ([['main1', 'Counter 1', 'main'], ['main2', 'Counter 2', 'main'], ['branch', 'Multiplan counter', 'branch']] as [$k, $name, $w]) {
            $this->tills[$k] = PosTerminal::create(['name' => $name, 'warehouse_id' => $this->wh[$w]->id]);
            DemoRecord::tag($this->tills[$k]);
        }

        // সাপ্লায়ার
        $sup = $this->suppliers();
        foreach (self::MORE_SUPPLIERS as $i => [$name, $contact, $address, $bin]) {
            $s = Supplier::create(['name' => $name, 'contact_person' => $contact, 'phone' => '0171100'.(2101 + $i), 'address' => $address, 'bin' => $bin]);
            DemoRecord::tag($s);
            $sup[] = $s;
        }
        foreach ($sup as $i => $s) {
            if (! $s->bin) {
                $s->update(['bin' => '0003'.(41000 + $i * 7).'-0101']);
            }
        }
        $this->stash['suppliers'] = $sup;

        $this->products = Product::whereIn('id', DemoRecord::idsOf(Product::class))->with('category')->get()->keyBy('id');
        // দামি জিনিসে ডিলারের দাম (৫–৮% কম)
        foreach ($this->products as $p) {
            $p->forceFill(['wholesale_price' => round((float) $p->price * mt_rand(92, 95) / 100 / 50) * 50, 'wholesale_min_qty' => 1])->saveQuietly();
        }

        // কাস্টমার গ্রুপ + কিছু পণ্যে গ্রুপের দাম
        $this->groups = [
            'retail' => CustomerGroup::create(['name' => 'Retail', 'price_basis' => 'retail', 'is_default' => true]),
            'corporate' => CustomerGroup::create(['name' => 'Corporate', 'price_basis' => 'discount', 'discount_percent' => 4]),
            'reseller' => CustomerGroup::create(['name' => 'Reseller', 'price_basis' => 'wholesale']),
            'student' => CustomerGroup::create(['name' => 'Student', 'price_basis' => 'discount', 'discount_percent' => 2]),
        ];
        DemoRecord::tag(array_values($this->groups));
        foreach ($this->products->filter(fn ($p) => (float) $p->price >= 30000)->take(14) as $p) {
            ProductGroupPrice::create(['product_id' => $p->id, 'customer_group_id' => $this->groups['corporate']->id, 'price' => round((float) $p->price * 0.95 / 100) * 100]);
        }

        // কাস্টমারের পুল: ডেমো কাস্টমার + সময়ের সাথে নতুন কাস্টমার (প্রথম কেনায় তৈরি)
        foreach ($this->stash['customers'] as $c) {
            [$area, $addr] = $this->areas[$c->id];
            $this->pool[] = ['name' => $c->name, 'phone' => $c->phone, 'area' => $area, 'address' => $addr, 'user_id' => $c->user_id];
        }
        for ($i = 0; $i < $this->n(650); $i++) {
            $first = mt_rand(1, 100) <= 60 ? self::FIRST_M[mt_rand(0, count(self::FIRST_M) - 1)] : self::FIRST_F[mt_rand(0, count(self::FIRST_F) - 1)];
            $inside = mt_rand(1, 100) <= 60;
            $this->pool[] = ['name' => $first.' '.self::LAST[mt_rand(0, count(self::LAST) - 1)], 'phone' => $this->freshPhone(),
                'area' => $inside ? 'inside_dhaka' : 'outside_dhaka', 'user_id' => null,
                'address' => $inside ? 'House '.mt_rand(1, 120).', Road '.mt_rand(1, 30).', '.self::DHAKA[mt_rand(0, count(self::DHAKA) - 1)].', Dhaka'
                    : 'Holding '.mt_rand(1, 400).', Ward '.mt_rand(1, 12).', '.self::OUTSIDE[mt_rand(0, count(self::OUTSIDE) - 1)]];
        }

        // কর্পোরেট ক্রেতা (গ্রুপ Corporate)
        foreach (self::CORPORATE as $i => [$biz, $contact, $addr]) {
            $c = Customer::create(['name' => $biz, 'phone' => '0191'.str_pad((string) (4400100 + $i * 37), 7, '0', STR_PAD_LEFT), 'business_name' => $biz, 'address' => $addr,
                'notes' => 'Contact: '.$contact, 'customer_group_id' => $this->groups['corporate']->id]);
            DemoRecord::tag($c);
            $this->corporate[] = $c;
        }

        // ডিলার (Wholesale)
        $ws = app(Wholesale::class);
        foreach (self::DEALERS as $i => [$biz, $owner, $addr]) {
            $c = $ws->add('0181'.str_pad((string) (5500100 + $i * 41), 7, '0', STR_PAD_LEFT), $owner, $biz, [300000, 500000, 200000][$i % 3]);
            $c->update(['address' => $addr, 'customer_group_id' => $this->groups['reseller']->id]);
            DemoRecord::tag($c);
            $this->dealers[] = $c;
        }

        // SR-এর রুট আর দোকান
        foreach (self::OUTLETS as $i => [$route, $shops]) {
            $sr = $i % 2 === 0 ? $this->u['sr1'] : $this->u['sr2'];
            $r = SrRoute::create(['name' => $route, 'sr_id' => $sr->id, 'days' => $i < 2 ? ['sat', 'mon', 'wed'] : ['sun', 'tue', 'thu']]);
            foreach ($shops as $j => $shop) {
                $c = Customer::create(['name' => explode(' ', $shop)[0].' (owner)', 'phone' => '0161'.str_pad((string) (6600100 + $i * 100 + $j * 7), 7, '0', STR_PAD_LEFT),
                    'business_name' => $shop, 'address' => 'Shop '.mt_rand(1, 80).', '.$route.', Dhaka']);
                DemoRecord::tag($c);
                $r->customers()->attach($c->id);
            }
        }

        // ভেন্ডর (মার্কেটপ্লেস): নিজের পণ্য, কমিশন
        $vs = app(VendorService::class);
        $this->stash['vendors'] = [];
        foreach ([['Gadget Corner BD', 'Rakib Hasan', 'accessories'], ['Print & Ink House', 'Shirin Akter', 'printers-power']] as $i => [$shop, $owner, $cat]) {
            $v = $vs->register(['shop_name' => $shop, 'name' => $owner, 'email' => 'demo.vendor'.($i + 1).'@example.com', 'password' => Str::random(24),
                'phone' => '0171100'.(2201 + $i), 'address' => 'Dhaka', 'payout_method' => 'bkash', 'payout_account' => '0171100'.(2201 + $i)], true, $this->admin);
            DemoRecord::tag($v);
            DemoRecord::tag(User::whereKey($v->user_id)->get(['id']));
            $this->stash['vendors'][] = $v;
            $kitParts = ['Redragon K552', 'Logitech G102', 'Havit H2002d', 'Logitech MK270', 'Microlab M-108', 'SanDisk 32GB'];
            $mine = $this->products->filter(fn ($p) => $p->category?->parent?->slug === $cat && ! $p->track_serial
                && ! collect($kitParts)->contains(fn ($k) => str_contains($p->getTranslation('name', 'en'), $k)))->take(4);
            foreach ($mine as $p) {
                $p->forceFill(['vendor_id' => $v->id, 'approval_status' => 'approved', 'commission_type' => 'percent', 'commission_value' => 12])->saveQuietly();
            }
        }

        // প্যাকেজ (Production / BOM): এক্সেসরিজ দিয়ে কম্বো
        $byName = fn (string $like) => $this->products->first(fn ($p) => str_contains($p->getTranslation('name', 'en'), $like));
        $this->stash['kits'] = [];
        foreach ([
            ['Gaming Combo Kit (Keyboard + Mouse + Headphone)', 8900, ['Redragon K552', 'Logitech G102', 'Havit H2002d']],
            ['Office Starter Kit (Combo + Speaker + Pen Drive)', 4300, ['Logitech MK270', 'Microlab M-108', 'SanDisk 32GB']],
        ] as [$name, $price, $parts]) {
            $kit = Product::create(['category_id' => $byName('Logitech MK270')?->category_id, 'name' => ['en' => $name, 'bn' => $name],
                'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)), 'sku' => 'PC-K'.(count($this->stash['kits']) + 1), 'price' => $price, 'stock' => 0,
                'unit' => 'pcs', 'status' => Product::STATUS_ACTIVE, 'short_description' => ['en' => 'Packed in our showroom: '.implode(', ', $parts).'.', 'bn' => 'আমাদের শোরুমে প্যাক করা: '.implode(', ', $parts).'।'],
                'warranty_months' => 6, 'warranty_type' => 'shop']);
            $kit->images()->create(['path' => $this->pic('keyboard', count($this->stash['kits']) + 2), 'alt' => $name, 'sort' => 0]);
            DemoRecord::tag($kit);
            foreach ($parts as $k => $part) {
                if ($m = $byName($part)) {
                    BomItem::create(['product_id' => $kit->id, 'material_id' => $m->id, 'qty' => 1, 'sort' => $k]);
                }
            }
            $this->stash['kits'][] = $kit;
            $this->products[$kit->id] = $kit;
        }

        // কর্মচারী
        $hr = Department::firstOrCreate(['name' => 'Showroom'], ['is_active' => true]);
        $field = Department::firstOrCreate(['name' => 'Sales & delivery'], ['is_active' => true]);
        $people = [
            ['manager', 'Showroom manager', 32000, $hr], ['cashier1', 'Cashier', 16000, $hr], ['cashier2', 'Cashier', 16000, $hr],
            ['cashier3', 'Branch in-charge', 20000, $hr], ['sr1', 'Sales representative', 15000, $field], ['sr2', 'Sales representative', 15000, $field],
            ['rider1', 'Delivery rider', 13000, $field], ['rider2', 'Delivery rider', 13000, $field],
            [null, 'Hardware technician', 22000, $hr, 'Demo Technician Arman'], [null, 'Store helper', 11000, $hr, 'Demo Helper Babul'],
        ];
        $this->stash['employees'] = [];
        foreach ($people as $i => $row) {
            [$key, $title, $salary, $dept] = $row;
            $des = Designation::firstOrCreate(['name' => $title, 'department_id' => $dept->id]);
            $e = Employee::create(['employee_code' => 'EMP-'.str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT), 'name' => $key ? $this->u[$key]->name : $row[4],
                'phone' => $key ? $this->u[$key]->phone : '0171100'.(3001 + $i), 'department_id' => $dept->id, 'designation_id' => $des->id,
                'user_id' => $key ? $this->u[$key]->id : null, 'joining_date' => $this->start->subDays(mt_rand(10, 200))->toDateString(),
                'employment_type' => 'full_time', 'status' => 'active', 'basic_salary' => $salary, 'salary_method' => $i % 3 === 0 ? 'bank' : 'cash',
                'branch_id' => $key === 'cashier3' ? $branch->id : null]);
            DemoRecord::tag($e);
            $this->stash['employees'][] = $e;
        }
        // সরকারি ছুটি (দুই বছর)
        for ($y = (int) $this->start->format('Y'); $y <= (int) now()->addYear()->format('Y'); $y++) {
            foreach (['02-21' => 'Language Martyrs Day', '03-26' => 'Independence Day', '04-14' => 'Bangla New Year', '05-01' => 'May Day', '12-16' => 'Victory Day'] as $md => $name) {
                Holiday::firstOrCreate(['date' => $y.'-'.$md], ['name' => $name]);
            }
        }

        // প্রি-অর্ডার: আসছে এমন দুটো নতুন মডেল
        foreach ([['Apple MacBook Air M4 13 inch 16GB 256GB', 158000], ['ASUS ROG Strix G16 Core i7 RTX 5060', 235000]] as $k => [$name, $price]) {
            $pp = Product::create(['category_id' => $byName('MacBook')?->category_id, 'name' => ['en' => $name, 'bn' => $name],
                'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)), 'sku' => 'PC-P'.($k + 1), 'price' => $price, 'stock' => 0, 'unit' => 'pcs',
                'status' => Product::STATUS_ACTIVE, 'preorder' => true, 'preorder_ships_on' => now()->addDays(static::$days + 20)->toDateString(),
                'short_description' => ['en' => 'Pre-order now — first stock arrives soon.', 'bn' => 'এখনই প্রি-অর্ডার করুন — প্রথম স্টক শীঘ্রই আসছে।'],
                'warranty_months' => 12, 'warranty_type' => 'brand', 'is_featured' => true]);
            $pp->images()->create(['path' => $this->pic('laptop', 7 + $k), 'alt' => $name, 'sort' => 0]);
            DemoRecord::tag($pp);
            $this->stash['preorder'][] = $pp;
            $this->products[$pp->id] = $pp;
        }

        // প্রথম দিনের বড় কেনা: প্রতিটা পণ্য, দুই শাখায়
        $this->restock('main', true);
        $this->restock('branch', true);
    }

    // ---------- দিন ----------
    private function simulateDay(CarbonImmutable $d): void
    {
        $friday = $d->dayOfWeek === Carbon::FRIDAY;
        $growth = 0.75 + 0.55 * $this->day / max(1, static::$days);              // ব্যবসা বাড়ছে
        $season = [1 => 1.15, 2 => 0.95, 3 => 1.0, 4 => 1.2, 5 => 0.95, 6 => 1.25, 7 => 0.9, 8 => 0.95, 9 => 1.05, 10 => 1.0, 11 => 1.1, 12 => 1.3][(int) $d->format('n')];
        $f = $growth * $season * ($friday ? 0.45 : 1.0);
        $rand = fn (float $avg) => max(0, (int) round($avg * $f * mt_rand(60, 140) / 100));

        // সকাল: আগের দিনের জমা কাজ (অর্ডারের ধাপ, চেক, বাকি আদায়…)
        $this->at($d->setTime(10, 15));
        $this->runTodo($d);

        // সপ্তাহে দুবার কেনা (শনি, মঙ্গল), সোমবার সাপ্লায়ারকে টাকা
        if (in_array($d->dayOfWeek, [Carbon::SATURDAY, Carbon::TUESDAY], true) && $this->day > 0) {
            $this->at($d->setTime(11, 0));
            $this->restock('main');
            if ($d->dayOfWeek === Carbon::SATURDAY) {
                $this->restock('branch');
            }
        }
        if ($d->dayOfWeek === Carbon::MONDAY) {
            $this->at($d->setTime(12, 0));
            $this->paySuppliers();
        }

        // শোরুমের বিক্রি (POS শিফট) — শুক্রবার শুধু বিকেলে
        $this->shift('main1', $this->u['cashier1'], $d, $rand(3.5));
        $this->shift('main2', $this->u['cashier2'], $d, $rand(1.5));
        $this->shift('branch', $this->u['cashier3'], $d, $rand(2));

        // New sale (ইনভয়েস): কর্পোরেট, ডিলার, সাধারণ
        for ($k = 0, $n = $rand(1.6); $k < $n; $k++) {
            $this->at($d->setTime(mt_rand(11, 19), mt_rand(0, 59)));
            $this->storeSale($d);
        }

        // অনলাইন অর্ডার
        for ($k = 0, $n = $rand(3.2); $k < $n; $k++) {
            $this->at($d->setTime(mt_rand(8, 23), mt_rand(0, 59)));
            $this->onlineOrder($d);
        }

        // SR-এর ভিজিট (শেষ ১০ মাস, কাজের দিন)
        if (! $friday && $this->day > static::$days - 300) {
            $this->fieldDay($d);
        }

        // সাবস্ক্রিপশন (রোজ সকালে আসল কমান্ডের মতো)
        $this->at($d->setTime(9, 0));
        $this->tryDo('subscriptions', function () use ($d) {
            $before = (int) Order::max('id');
            app(Subscriptions::class)->runDue();
            foreach (Order::where('id', '>', $before)->pluck('id') as $id) {
                $this->plan($id, $d);
            }
        });

        // মাঝে মাঝে
        $this->at($d->setTime(16, 0));
        if (mt_rand(1, 100) <= 32) {
            $this->helpdesk($d);
        }
        if (mt_rand(1, 100) <= 22) {
            $this->warrantyClaim($d);
        }
        if (mt_rand(1, 100) <= 8) {
            $this->customerReturn();
        }
        if (mt_rand(1, 100) <= 4) {
            $this->damage();
        }

        // খরচ
        $this->expenses($d);

        // মাসের শুরু: বেতন, ট্রান্সফার, কম্বো বানানো, গিফট কার্ড, ভেন্ডরের হিসাব, SR টার্গেট
        if ((int) $d->format('j') === 1 && $this->day > 0) {
            $this->monthStart($d);
        }
        if ((int) $d->format('j') === 15) {
            $this->at($d->setTime(15, 0));
            $this->purchaseReturn();
            $this->tryDo('transfer', fn () => $this->transfer($d));
        }
        // প্রতি ৩ মাসে শাখায় স্টক গণনা
        if ((int) $d->format('j') === 20 && in_array((int) $d->format('n'), [3, 6, 9, 12], true)) {
            $this->at($d->setTime(18, 0));
            $this->tryDo('count', fn () => $this->stockCount());
        }

        // হাজিরা (রাতে, দিন শেষে)
        $this->at($d->setTime(21, 30));
        $this->attendance($d);

        // ভিজিটর
        $this->visitors($d, $f);
    }

    private function tryDo(string $what, callable $fn): mixed
    {
        if (Carbon::now()->gt($this->realNow)) {
            return null; // আজকের দিনে এখনো যা ঘটেনি
        }
        $t = microtime(true);
        try {
            return DB::transaction($fn);
        } catch (\Throwable $e) {
            $this->warn[] = $what.': '.Str::limit($e->getMessage(), 120);

            return null;
        } finally {
            $this->timing[$what] = ($this->timing[$what] ?? 0) + microtime(true) - $t;
        }
    }

    /** পরের কোনো দিনের কাজ */
    private function later(int $days, string $what, mixed $data): void
    {
        $this->todo[$this->day + max(1, $days)][] = [$what, $data];
    }

    private function runTodo(CarbonImmutable $d): void
    {
        $jobs = $this->todo[$this->day] ?? [];
        unset($this->todo[$this->day]);
        foreach ($jobs as $k => [$what, $data]) {
            $this->at($d->setTime(10 + intdiv($k, 12) % 9, ($k * 5) % 60));
            $this->tryDo($what, fn () => $this->job($what, $data, $d));
        }
    }

    private function job(string $what, mixed $data, CarbonImmutable $d): void
    {
        $status = app(OrderStatusService::class);
        $staff = $this->u['staff'.mt_rand(1, 2)] ?? $this->admin;
        switch ($what) {
            case 'confirm':
                $o = Order::find($data);
                if ($o && $o->status === Order::PENDING) {
                    $status->change($o, mt_rand(1, 100) <= 9 ? Order::CANCELLED : Order::CONFIRMED, null, $staff);
                    if ($o->fresh()->status === Order::CONFIRMED) {
                        $this->later(mt_rand(0, 1) ?: 1, 'ship', $o->id);
                    }
                }
                break;
            case 'ship':
                $o = Order::with('items')->find($data);
                if (! $o || $o->status !== Order::CONFIRMED) {
                    break;
                }
                $this->assignSerials($o);
                $inside = $o->area_type === 'inside_dhaka';
                if ($inside && mt_rand(1, 100) <= 55) {
                    $rider = $this->u[mt_rand(0, 1) ? 'rider1' : 'rider2'];
                    $s = app(CourierManager::class)->send($o, Shipment::RIDER, ['rider_id' => $rider->id], $staff);
                    $this->later(mt_rand(1, 2), 'rider', $s->id);
                } else {
                    $name = ['Pathao', 'Steadfast', 'RedX', 'Paperfly'][mt_rand(0, 3)];
                    $code = strtoupper(substr($name, 0, 2)).$d->format('ymd').mt_rand(10000, 99999);
                    app(CourierManager::class)->send($o, 'manual', ['courier_name' => $name, 'tracking_code' => $code], $staff);
                    if ($o->fresh()->status === Order::CONFIRMED) {
                        $status->change($o->fresh(), Order::SHIPPED, null, $staff);
                    }
                    $this->later(1, 'transit', $o->id);
                }
                break;
            case 'transit':
                $o = Order::find($data);
                if ($o && $o->status === Order::SHIPPED) {
                    $status->change($o, Order::PROCESSING, 'With the courier for delivery', null, 'courier_webhook');
                    $this->later(mt_rand(1, 3), 'arrive', $o->id);
                }
                break;
            case 'arrive':
                $o = Order::find($data);
                if ($o && $o->status === Order::PROCESSING) {
                    $back = mt_rand(1, 100) <= 9;
                    $status->change($o, $back ? Order::RETURNED : Order::DELIVERED, $back ? 'Customer refused' : null, null, 'courier_webhook');
                    $o->shipments()->where('is_final', false)->update(['is_final' => true, 'courier_status' => $back ? 'Returned' : 'Delivered']);
                    if ($back) {
                        $this->later(mt_rand(2, 4), 'restock_return', $o->id);
                    }
                }
                break;
            case 'rider':
                $s = Shipment::find($data);
                if (! $s || $s->is_final) {
                    break;
                }
                $rider = User::find($s->rider_id);
                mt_rand(1, 100) <= 93 ? app(Riders::class)->delivered($s, $rider) : app(Riders::class)->returned($s, 'Customer not at home, refused', $rider);
                if ($s->fresh()->order?->status === Order::RETURNED) {
                    $this->later(1, 'restock_return', $s->order_id);
                } else {
                    $this->later(1, 'rider_cash', $s->rider_id);
                }
                break;
            case 'rider_cash':
                $rider = User::find($data);
                $ids = Riders::unsettled($rider->id)->pluck('id')->all();
                if ($ids) {
                    app(Riders::class)->deposit($rider, $ids, mt_rand(1, 100) <= 70 ? 'cash' : 'bkash', 'Evening cash', $this->u['manager']);
                }
                break;
            case 'restock_return':
                $o = Order::find($data);
                $r = $o ? \App\Models\ReturnRequest::where('order_id', $o->id)->whereIn('status', ['requested', 'approved'])->first() : null;
                if ($r) {
                    $svc = app(ReturnService::class);
                    if ($r->status === 'requested') {
                        $svc->approve($r, $this->u['manager']);
                    }
                    $r = $r->fresh('items');
                    $svc->receive($r, $this->wh['main']->id, $r->items->mapWithKeys(fn ($i) => [$i->id => 'restock'])->all(), $this->u['manager']);
                    $svc->complete($r->fresh(), 'none');
                }
                break;
            case 'collect':
                [$cid, $amount] = $data;
                $c = Customer::find($cid);
                $due = $c ? (float) CustomerPayments::summary($c)['due'] : 0;
                if ($due > 0) {
                    $amt = min($due, $amount ?: $due);
                    app(CustomerPayments::class)->receive($c, $amt, ['cash', 'bkash', 'bank', 'cash'][mt_rand(0, 3)], null, 'Due collection', $this->u['manager']);
                }
                break;
            case 'cheque':
                $ch = Cheque::find($data);
                if ($ch && $ch->status === 'pending') {
                    if (mt_rand(1, 100) <= 12) {
                        app(Cheques::class)->bounce($ch, $this->u['manager'], 'Insufficient funds');
                        $this->later(mt_rand(5, 15), 'collect', [$ch->customer_id, 0]);
                    } else {
                        app(Cheques::class)->clear($ch, $this->u['manager']);
                    }
                }
                break;
            case 'claim':
                $this->claimStep((int) $data);
                break;
            case 'ticket':
                $t = \App\Models\Ticket::find($data);
                if ($t && ! in_array($t->status, ['solved', 'closed'], true)) {
                    $hd = app(Helpdesk::class);
                    $hd->staffReply($t, ['We checked it — all fixed now. Thank you for your patience!', 'Your parcel is out for delivery today.', 'Refund sent to your bKash.', 'The technician will call you today.'][mt_rand(0, 3)],
                        $this->u['staff1'] ?? $this->admin, solve: true);
                }
                break;
            case 'redeem':
                [$code, $cid] = $data;
                app(GiftCards::class)->redeem($code, Customer::find($cid), $this->u['cashier1']);
                break;
            case 'transfer_in':
                $t = StockTransfer::find($data);
                if ($t && $t->status === 'in_transit') {
                    app(StockService::class)->receiveTransfer($t, $this->u['cashier3']->id);
                }
                break;
        }
    }

    // ---------- কেনা ----------
    /** স্টক কম হলে কেনা (প্রথম দিনে সবকিছু) — সাপ্লায়ার ধরে আলাদা পারচেজ */
    private function restock(string $where, bool $first = false): void
    {
        $whId = $this->wh[$where]->id;
        $stock = app(StockService::class);
        $want = [];
        foreach ($this->products as $p) {
            if ($p->preorder || BomItem::where('product_id', $p->id)->exists() || $p->vendor_id && $where === 'branch') {
                continue;
            }
            $big = (float) $p->price >= 10000;
            $target = $big ? ($where === 'main' ? mt_rand(3, 6) : mt_rand(1, 3)) : ($where === 'main' ? mt_rand(18, 40) : mt_rand(6, 14));
            if ((float) $p->price >= 100000) {
                $target = max(1, intdiv($target, 2));
            }
            $have = $stock->qtyIn($whId, $p->id);
            if ($have <= ($big ? 1 : intdiv($target, 3)) || ($first && $have < $target)) {
                $want[$p->id] = $target - (int) $have;
            }
        }
        if (! $want) {
            return;
        }
        $sup = $this->stash['suppliers'];
        $chunks = [];
        foreach ($want as $pid => $qty) {
            $p = $this->products[$pid];
            if ($p->vendor_id) { // ভেন্ডর নিজের মাল দিয়ে যায় (শোরুম কেনে না)
                $this->tryDo('vendor stock', fn () => $stock->adjust($pid, null, $whId, $qty, 'Stock from vendor', 'opening'));

                continue;
            }
            $chunks[$sup[$p->category_id % count($sup)]->id][$pid] = $qty;
        }
        $svc = app(PurchaseService::class);
        foreach ($chunks as $sid => $lines) {
            $this->tryDo('purchase', function () use ($sid, $lines, $whId, $svc, $first) {
                $po = Purchase::create(['purchase_no' => Purchase::nextNumber(), 'supplier_id' => $sid, 'warehouse_id' => $whId, 'purchase_date' => now()->toDateString(),
                    'supplier_invoice' => 'INV-'.mt_rand(10000, 99999), 'status' => Purchase::ORDERED, 'other_cost' => $first ? 1500 : mt_rand(0, 4) * 250,
                    'paid' => 0, 'note' => $first ? 'Opening stock for the showroom' : null, 'created_by' => $this->u['manager']->id ?? null]);
                // কেনা দাম সময়ের সাথে একটু ওঠানামা
                $drift = 0.97 + 0.05 * sin($this->day / 60);
                foreach ($lines as $pid => $qty) {
                    $p = $this->products[$pid];
                    $cost = round(max(10, (float) ($p->cost_price ?: $p->price * 0.8)) * $drift * mt_rand(98, 102) / 100, 2);
                    $serials = null;
                    if ($p->track_serial) {
                        $codes = [];
                        for ($k = 0; $k < $qty; $k++) {
                            $codes[] = $this->serialFor($p);
                        }
                        $serials = implode("\n", $codes);
                    }
                    PurchaseItem::create(['purchase_id' => $po->id, 'product_id' => $pid, 'description' => $p->getTranslation('name', 'en'), 'qty' => $qty,
                        'unit_cost' => $cost, 'line_total' => round($qty * $cost, 2), 'serials' => $serials]);
                }
                $svc->recalc($po);
                $svc->receive($po, $this->u['manager']);
                $total = (float) $po->fresh()->total - (float) $po->fresh()->paid;
                $pay = $total <= 0 ? 0 : ($first ? 0.6 : [1.0, 0.5, 0.0, 1.0, 0.3][mt_rand(0, 4)]);
                if ($pay > 0) {
                    $svc->pay($po->fresh(), round($total * $pay, 2), app(ChartOfAccounts::class)->get($total > 50000 ? 'bank' : 'cash')->id, null, $this->u['manager']);
                }
                $this->poCount++;
            });
        }
    }

    private function paySuppliers(): void
    {
        foreach ($this->stash['suppliers'] as $s) {
            $this->tryDo('supplier pay', function () use ($s) {
                $due = (float) SupplierPayments::summary($s)['due'];
                if ($due > 20000 && mt_rand(1, 100) <= 70) {
                    app(SupplierPayments::class)->pay($s, min($due, round($due * mt_rand(40, 100) / 100, -2) ?: $due), app(ChartOfAccounts::class)->get('bank')->id,
                        'TT-'.mt_rand(100000, 999999), 'Weekly payment', $this->u['manager']);
                }
            });
        }
    }

    // ---------- শোরুমের বিক্রি ----------
    private function shift(string $till, User $cashier, CarbonImmutable $d, int $sales): void
    {
        $friday = $d->dayOfWeek === Carbon::FRIDAY;
        if ($sales === 0 && $till !== 'main1') {
            return;
        }
        $pos = app(PosService::class);
        $this->at($d->setTime($friday ? 15 : 10, 0));
        $session = $this->tryDo('open shift', fn () => $pos->openSession($this->tills[$till], $cashier, 5000));
        if (! $session) {
            return;
        }
        $open = $friday ? 15 * 60 + 15 : 10 * 60 + 15;
        $close = 20 * 60 + 30;
        for ($k = 0; $k < $sales; $k++) {
            $m = $open + (int) (($k + 1) * ($close - $open) / ($sales + 1)) + mt_rand(-10, 10);
            $this->at($d->setTime(intdiv($m, 60), $m % 60, mt_rand(0, 59)));
            $this->tryDo('pos sale', fn () => $this->posSale($session, $cashier));
        }
        // ড্রয়ার: মাঝে মাঝে ব্যাংকে জমা
        $this->at($d->setTime(19, 45));
        $sum = $pos->summary($session->fresh());
        if ((float) $sum['expected'] > 60000) {
            $this->tryDo('cash out', fn () => $pos->cashMovement($session->fresh(), 'out', round(((float) $sum['expected'] - 10000) / 1000) * 1000, 'Deposit to bank', $cashier, 'bank'));
        }
        $this->at($d->setTime(20, 40));
        $sum = $pos->summary($session->fresh());
        $short = mt_rand(1, 100) <= 6 ? -mt_rand(1, 5) * 100 : 0;
        $this->tryDo('close shift', fn () => $pos->closeSession($session->fresh(), (float) $sum['expected'] + $short, $short ? 'Short in drawer' : null));
        DemoRecord::tag($session);
    }

    /** POS-এর এক বিক্রি: সিরিয়ালের পণ্য স্ক্যান, ক্যাশ/বিকাশ/কার্ড/ভাগ করে/বাকি */
    private function posSale(PosSession $session, User $cashier): void
    {
        $pos = app(PosService::class);
        $whId = $session->terminal->warehouse_id;
        $t0 = microtime(true);
        $items = $this->pickItems($whId, mt_rand(1, 100) <= 70 ? 1 : mt_rand(2, 3), true);
        $this->timing['  pick'] = ($this->timing['  pick'] ?? 0) + microtime(true) - $t0;
        if (! $items) {
            return;
        }
        $who = mt_rand(1, 100) <= 45 ? $this->pool[mt_rand(0, count($this->pool) - 1)] : null;
        $t0 = microtime(true);
        $q = $pos->quote($session, $items, 0, null, $who['phone'] ?? null);
        $this->timing['  quote'] = ($this->timing['  quote'] ?? 0) + microtime(true) - $t0;
        if ($q['errors'] || ! $q['lines']) {
            return;
        }
        $total = (float) $q['total'];
        $roll = mt_rand(1, 100);
        $disc = $total > 20000 && mt_rand(1, 100) <= 30 ? (float) (round($total * mt_rand(1, 2) / 100 / 100) * 100) : 0;
        $total -= $disc;
        $payments = match (true) {
            $roll <= 48 => [['method' => 'cash', 'amount' => $total, 'tendered' => ceil($total / 500) * 500]],
            $roll <= 70 => [['method' => 'bkash', 'amount' => $total, 'reference' => 'BK'.Str::upper(Str::random(8))]],
            $roll <= 84 => [['method' => 'card', 'amount' => $total, 'reference' => 'CARD-'.mt_rand(1000, 9999)]],
            $roll <= 92 => [['method' => 'cash', 'amount' => round($total / 2)], ['method' => 'card', 'amount' => $total - round($total / 2)]],
            default => $who ? [['method' => 'cash', 'amount' => round($total * mt_rand(30, 70) / 100, -2)]] : [['method' => 'cash', 'amount' => $total]],
        };
        $data = ['items' => $items, 'payments' => $payments, 'discount' => $disc];
        if ($who) {
            $data += ['phone' => $who['phone'], 'name' => $who['name']];
        }
        $t0 = microtime(true);
        if (getenv('DEMO_SQL') && ! isset($this->stash['sqlon'])) {
            $this->stash['sqlon'] = 1;
            DB::listen(function ($q) {
                if (! empty($this->stash['sqlcap'])) {
                    $k = Str::limit(preg_replace('/\\d+/', '#', $q->sql), 140);
                    $this->stash['sql'][$k] = [($this->stash['sql'][$k][0] ?? 0) + 1, ($this->stash['sql'][$k][1] ?? 0) + $q->time];
                }
            });
        }
        $this->stash['sqlcap'] = true;
        $order = $pos->checkout($session, $data, $cashier);
        $this->stash['sqlcap'] = false;
        $this->timing['  checkout'] = ($this->timing['  checkout'] ?? 0) + microtime(true) - $t0;
        $this->timing['  #pos'] = ($this->timing['  #pos'] ?? 0) + 1;
        DemoRecord::tag($order);
        $paid = array_sum(array_column($payments, 'amount'));
        if ($who && $paid + 0.5 < $total) {
            // বাকি: পরে আদায় (কিছু কিস্তিতে)
            if (mt_rand(1, 100) <= 30) {
                app(DueBook::class)->makePlan($order->fresh(), 2, now()->addDays(15)->toDateString(), 15, $this->u['manager']);
            }
            $this->later(mt_rand(7, 45), 'collect', [$order->customer_id, mt_rand(1, 100) <= 60 ? 0 : round(($total - $paid) / 2)]);
        }
    }

    /** গুদামে আছে এমন পণ্য বাছাই; সিরিয়ালের পণ্যে স্টকে থাকা একটা সিরিয়াল */
    private function pickItems(int $whId, int $lines, bool $serials): array
    {
        $stock = app(StockService::class);
        $items = [];
        $tries = 0;
        while (count($items) < $lines && $tries++ < 12) {
            $p = $this->products->random();
            if ($p->preorder || isset($items[$p->id]) || $stock->qtyIn($whId, $p->id) < 1) {
                continue;
            }
            // দামি জিনিস কম বিক্রি হয়
            if ((float) $p->price > 60000 && mt_rand(1, 100) <= 55) {
                continue;
            }
            $line = ['product_id' => $p->id, 'qty' => (float) $p->price < 3000 && mt_rand(1, 100) <= 25 ? 2 : 1];
            if ($p->track_serial) {
                $line['qty'] = 1;
                if ($serials) {
                    $code = ProductSerial::where('product_id', $p->id)->where('warehouse_id', $whId)->where('status', ProductSerial::IN_STOCK)->inRandomOrder()->value('serial');
                    if (! $code) {
                        continue;
                    }
                    $line['serials'] = [$code];
                }
            }
            if ($stock->qtyIn($whId, $p->id) < $line['qty']) {
                $line['qty'] = 1;
            }
            $items[$p->id] = $line;
        }

        return array_values($items);
    }

    /** New sale: কর্পোরেট (ব্যাংক/চেক/বাকি), ডিলার (বাকি/ব্যাংক), সাধারণ (ক্যাশ/কার্ড/ভাগ করে) */
    private function storeSale(CarbonImmutable $d): void
    {
        $this->tryDo('store sale', function () use ($d) {
            $roll = mt_rand(1, 100);
            $whId = mt_rand(1, 100) <= 80 ? $this->wh['main']->id : $this->wh['branch']->id;
            $by = $whId === $this->wh['branch']->id ? $this->u['cashier3'] : $this->u['manager'];
            if ($roll <= 30) {
                $c = $this->corporate[mt_rand(0, count($this->corporate) - 1)];
                $who = ['phone' => $c->phone, 'name' => $c->name, 'address' => $c->address];
                $type = ['bank', 'cheque', 'credit', 'bank', 'cheque'][mt_rand(0, 4)];
                $items = $this->pickItems($whId, mt_rand(1, 3), true);
                foreach ($items as &$it) {
                    if (empty($it['serials']) && (float) $this->products[$it['product_id']]->price < 20000) {
                        $it['qty'] = mt_rand(2, 6);
                    }
                }
                unset($it);
            } elseif ($roll <= 45) {
                $c = $this->dealers[mt_rand(0, count($this->dealers) - 1)];
                $who = ['phone' => $c->phone, 'name' => $c->name, 'address' => $c->address];
                $type = ['credit', 'bank', 'mixed'][mt_rand(0, 2)];
                $items = $this->pickItems($whId, mt_rand(2, 4), true);
            } else {
                $p = $this->pool[mt_rand(0, count($this->pool) - 1)];
                $who = ['phone' => $p['phone'], 'name' => $p['name'], 'address' => $p['address']];
                $type = ['cash', 'cash', 'card', 'mixed', 'credit'][mt_rand(0, 4)];
                $items = $this->pickItems($whId, mt_rand(1, 2), true);
            }
            if (! $items) {
                return;
            }
            $stock = app(StockService::class);
            foreach ($items as $k => $it) {
                $have = $stock->qtyIn($whId, $it['product_id']);
                if ($have < $it['qty']) {
                    $items[$k]['qty'] = max(1, (int) $have);
                }
            }
            $q = app(StoreSales::class)->quote($whId, $items, 0, $who['phone'], $by);
            if ($q['errors'] ?? false) {
                return;
            }
            $total = (float) $q['total'];
            $data = $who + ['warehouse_id' => $whId, 'items' => $items, 'sale_type' => $type, 'payments' => []];
            if ($type === 'cheque') {
                $data['cheque'] = ['cheque_no' => (string) mt_rand(100000, 999999), 'bank_name' => ['City Bank', 'BRAC Bank', 'Dutch-Bangla Bank', 'Islami Bank', 'Eastern Bank'][mt_rand(0, 4)],
                    'cheque_date' => $d->addDays(mt_rand(0, 7))->toDateString()];
            } elseif (in_array($type, ['cash', 'card', 'bank'], true)) {
                $data['paid_amount'] = $total;
                $data['payments'] = [['method' => $type, 'amount' => $total]];
                $data['reference'] = $type === 'bank' ? 'NPSB-'.mt_rand(100000, 999999) : null;
            } elseif ($type === 'mixed') {
                $part = round($total * mt_rand(30, 60) / 100, -2);
                $data['payments'] = [['method' => 'cash', 'amount' => $part], ['method' => 'bkash', 'amount' => round($total - $part, 2), 'reference' => 'BK'.Str::upper(Str::random(8))]];
            }
            $order = app(StoreSales::class)->create($data, $by);
            DemoRecord::tag($order);
            if ($type === 'cheque') {
                if ($ch = Cheque::where('order_id', $order->id)->first()) {
                    $this->later(mt_rand(3, 9), 'cheque', $ch->id);
                }
            } elseif ($type === 'credit') {
                $this->later(mt_rand(10, 45), 'collect', [$order->customer_id, 0]);
            }
        });
    }

    // ---------- অনলাইন ----------
    private function onlineOrder(CarbonImmutable $d): void
    {
        $this->tryDo('online order', function () use ($d) {
            $who = $this->pool[mt_rand(0, count($this->pool) - 1)];
            $roll = mt_rand(1, 100);
            $source = $roll <= 42 ? Order::SOURCE_WEBSITE : ($roll <= 60 ? Order::SOURCE_FACEBOOK : ($roll <= 72 ? Order::SOURCE_PHONE : ($roll <= 82 ? Order::SOURCE_WHATSAPP : Order::SOURCE_LANDING)));
            $lp = $source === Order::SOURCE_LANDING && $this->landings ? $this->landings[mt_rand(0, count($this->landings) - 1)] : null;
            if ($source === Order::SOURCE_LANDING && ! $lp) {
                $source = Order::SOURCE_WEBSITE;
            }
            $items = $lp ? [['product_id' => $lp->product_id, 'qty' => 1]] : array_map(fn ($i) => \Illuminate\Support\Arr::except($i, 'serials'), $this->pickItems($this->wh['main']->id, mt_rand(1, 100) <= 75 ? 1 : 2, false));
            if (! $items || app(StockService::class)->qtyIn($this->wh['main']->id, $items[0]['product_id']) < 1) {
                return;
            }
            // প্রি-অর্ডার (শেষ ৩০ দিনে)
            if ($this->day > static::$days - 30 && mt_rand(1, 100) <= 6 && ! empty($this->stash['preorder'])) {
                $items = [['product_id' => $this->stash['preorder'][mt_rand(0, 1)]->id, 'qty' => 1]];
            }
            $manual = in_array($source, [Order::SOURCE_FACEBOOK, Order::SOURCE_PHONE, Order::SOURCE_WHATSAPP], true);
            $est = collect($items)->sum(fn ($i) => (float) $this->products[$i['product_id']]->effectivePrice() * $i['qty']);
            $fits = array_values(array_filter($this->stash['coupons'], fn ($c) => (float) $c->min_order <= $est));
            $coupon = ! $lp && $fits && mt_rand(1, 100) <= 7 ? $fits[mt_rand(0, count($fits) - 1)]->code : null;
            $order = app(OrderService::class)->place([
                'name' => $who['name'], 'phone' => $who['phone'], 'address' => $who['address'],
                'delivery_zone_id' => $this->zones[$who['area']]->id, 'items' => $items, 'payment_method' => 'cod', 'coupon' => $coupon,
                'note' => mt_rand(1, 100) <= 12 ? 'Please call before delivery.' : null,
            ], $source, [
                'user_id' => $who['user_id'], 'created_by' => $manual ? ($this->u['staff'.mt_rand(1, 2)] ?? $this->admin)->id : null,
                'landing_page_id' => $lp?->id, 'locale' => mt_rand(1, 100) <= 60 ? 'bn' : 'en',
                'utm_source' => in_array($source, [Order::SOURCE_WEBSITE, Order::SOURCE_LANDING], true) && mt_rand(1, 100) <= 45 ? 'facebook' : null,
                'utm_campaign' => $lp?->slug,
            ]);
            DemoRecord::tag($order);
            if ($order->items->contains(fn ($i) => $this->products[$i->product_id]?->preorder ?? false)) {
                return; // প্রি-অর্ডার: স্টক আসার অপেক্ষায়
            }
            $this->plan($order->id, $d);
            // কিছু কাস্টমার মাসে মাসে কালি/টোনার নেন (সাবস্ক্রিপশন)
            $first = $this->products[$items[0]['product_id']] ?? null;
            if ($first && $who['user_id'] && str_contains(strtolower($first->getTranslation('name', 'en')), 'ink') && mt_rand(1, 100) <= 40) {
                app(Subscriptions::class)->fromOrder($order, 'month', $this->admin);
            }
        });
    }

    /** অর্ডারের পরের ধাপ: কনফার্ম (কল) → … */
    private function plan(int $orderId, CarbonImmutable $d): void
    {
        $this->later(1, 'confirm', $orderId);
    }

    private function assignSerials(Order $o): void
    {
        $ser = app(Serials::class);
        foreach ($o->items as $it) {
            $p = $this->products[$it->product_id] ?? null;
            if (! $p || ! $p->track_serial) {
                continue;
            }
            $need = (int) round((float) $it->qty) - count(Serials::assignedTo($it));
            if ($need <= 0) {
                continue;
            }
            $codes = ProductSerial::where('product_id', $p->id)->where('warehouse_id', $this->wh['main']->id)->where('status', ProductSerial::IN_STOCK)->limit($need)->pluck('serial')->all();
            $ser->assign($it, $codes, $this->admin, $this->wh['main']->id);
        }
    }

    // ---------- SR ----------
    private function fieldDay(CarbonImmutable $d): void
    {
        $key = strtolower(substr($d->format('D'), 0, 3));
        foreach (SrRoute::with('customers')->get() as $route) {
            if (! in_array($key, (array) $route->days, true)) {
                continue;
            }
            $sr = User::find($route->sr_id);
            foreach ($route->customers->shuffle()->take(mt_rand(2, 4)) as $k => $shop) {
                $this->at($d->setTime(11 + $k, mt_rand(0, 59)));
                $this->tryDo('sr visit', function () use ($sr, $shop, $route, $d) {
                    $roll = mt_rand(1, 100);
                    if ($roll <= 42) {
                        $items = [];
                        foreach (array_map(fn ($i) => \Illuminate\Support\Arr::except($i, 'serials'), $this->pickItems($this->wh['main']->id, mt_rand(1, 3), false)) as $it) {
                            if (! $this->products[$it['product_id']]->track_serial) {
                                $it['qty'] = mt_rand(2, 10);
                                if (app(StockService::class)->qtyIn($this->wh['main']->id, $it['product_id']) >= $it['qty']) {
                                    $items[] = $it;
                                }
                            }
                        }
                        if ($items) {
                            $o = app(FieldSales::class)->takeOrder($sr, $shop, $items, $route->id, null, 23.75 + mt_rand(0, 900) / 10000, 90.36 + mt_rand(0, 900) / 10000);
                            DemoRecord::tag($o);
                            $this->plan($o->id, $d);

                            return;
                        }
                    }
                    app(FieldSales::class)->noOrder($sr, $shop, $roll <= 90 ? 'no_order' : 'closed', $roll <= 90 ? ['Has enough stock', 'Will order next week', 'Price is high', 'Owner not in shop'][mt_rand(0, 3)] : null, $route->id);
                });
            }
        }
    }

    // ---------- মাঝে মাঝে ----------
    private function helpdesk(CarbonImmutable $d): void
    {
        $this->tryDo('ticket', function () {
            $o = Order::whereIn('source', [Order::SOURCE_WEBSITE, Order::SOURCE_FACEBOOK, Order::SOURCE_PHONE])->where('created_at', '>=', now()->subDays(20))->inRandomOrder()->first();
            if (! $o) {
                return;
            }
            [$cat, $subject, $body] = [
                ['delivery', 'Where is my parcel?', 'I ordered 3 days ago, when will it arrive?'],
                ['product', 'Laptop runs hot', 'The new laptop gets hot while charging. Is it normal?'],
                ['return', 'Wrong colour mouse', 'I got a black mouse but ordered white. Can I exchange?'],
                ['payment', 'Refund not received', 'My order was cancelled, I paid delivery charge by bKash.'],
                ['order', 'Change delivery address', 'Please send it to my office instead.'],
                ['other', 'Need Windows activation', 'Can your technician activate Windows for me?'],
            ][mt_rand(0, 5)];
            $t = app(Helpdesk::class)->open(['name' => $o->name, 'phone' => $o->phone, 'order_no' => $o->order_no, 'subject' => $subject, 'body' => $body,
                'category' => $cat, 'priority' => ['low', 'normal', 'normal', 'high'][mt_rand(0, 3)]], mt_rand(0, 1) ? 'phone' : 'web', null, $this->u['staff1'] ?? $this->admin);
            DemoRecord::tag($t);
            if ($this->day < static::$days - 2 || mt_rand(0, 1)) {
                $this->later(mt_rand(1, 3), 'ticket', $t->id);
            }
        });
    }

    private function warrantyClaim(CarbonImmutable $d): void
    {
        $this->tryDo('claim', function () {
            $s = ProductSerial::where('status', ProductSerial::SOLD)->whereNotNull('warranty_until')->where('warranty_until', '>', now())
                ->where('sold_at', '<', now()->subDays(20))->inRandomOrder()->first();
            if (! $s) {
                return;
            }
            $c = app(Warranty::class)->open($s, null, ['problem' => ['Does not turn on.', 'Screen has a line of dead pixels.', 'Fan makes a loud noise.', 'Some keys not working.',
                'Restarts by itself.', 'Not detected by the computer.', 'Battery drains very fast.', 'WiFi keeps dropping.'][mt_rand(0, 7)]], $this->u['manager']);
            DemoRecord::tag($c);
            $this->later(1, 'claim', $c->id);
        });
    }

    private function claimStep(int $id): void
    {
        $w = app(Warranty::class);
        $c = \App\Models\WarrantyClaim::find($id);
        $by = $this->u['manager'];
        if (! $c) {
            return;
        }
        $next = fn (int $days) => $this->later($days, 'claim', $c->id);
        match ($c->status) {
            'received' => [$w->checking($c, $by), $next(mt_rand(1, 2))],
            'checking' => mt_rand(1, 100) <= 40
                ? [$w->toSupplier($c, $c->serial?->supplier_id, $by), $next(mt_rand(7, 20))]
                : (mt_rand(1, 100) <= 8 ? $w->cancel($c, 'Physical damage — not covered by warranty.', $by)
                    : [$w->resolve($c, 'repaired', mt_rand(1, 100) <= 25 ? 500 : 0, 'Fixed by our technician.', $by), $next(mt_rand(1, 3))]),
            'at_supplier' => [$w->backFromSupplier($c, $by), $next(1)],
            'back_from_supplier' => [$w->resolve($c, 'repaired', 0, 'Repaired by the brand service center.', $by), $next(mt_rand(1, 3))],
            'ready' => $w->deliver($c, 'cash', $by),
            default => null,
        };
    }

    /** ডেলিভারির পরে কাস্টমারের রিটার্ন (ত্রুটি) — অনুমোদন, মাল গ্রহণ, টাকা ফেরত/ওয়ালেট */
    private function customerReturn(): void
    {
        $this->tryDo('return', function () {
            $o = Order::where('status', Order::DELIVERED)->whereNotIn('source', Order::COUNTER_SOURCES)->where('delivered_at', '>=', now()->subDays(6))
                ->whereNotIn('id', \App\Models\ReturnRequest::select('order_id'))->with('items')->inRandomOrder()->first();
            if (! $o) {
                return;
            }
            $it = $o->items->first(fn ($i) => ! ($this->products[$i->product_id]->track_serial ?? true));
            if (! $it) {
                return;
            }
            $svc = app(ReturnService::class);
            $r = $svc->create($o, [['order_item_id' => $it->id, 'qty' => 1]], ['quality', 'wrong_item', 'damaged'][mt_rand(0, 2)], 'Customer called the hotline.', [], 'admin', 'customer', $this->u['staff1'] ?? $this->admin);
            if ($r->fresh()->status === 'requested') {
                $svc->approve($r, $this->u['manager']);
            }
            $svc->receive($r->fresh('items'), $this->wh['main']->id, [$r->items->first()->id => mt_rand(0, 1) ? 'restock' : 'damaged'], $this->u['manager']);
            $amount = (float) $it->unit_price;
            mt_rand(1, 100) <= 40
                ? $svc->complete($r->fresh(), 'wallet', $amount)
                : $svc->complete($r->fresh(), 'bkash', $amount, app(ChartOfAccounts::class)->get('bkash')->id, 'BK'.Str::upper(Str::random(8)));
            DemoRecord::tag($r);
        });
    }

    private function damage(): void
    {
        $this->tryDo('damage', function () {
            $p = $this->products->filter(fn ($p) => ! $p->track_serial && (float) $p->price < 5000)->random();
            if (app(StockService::class)->qtyIn($this->wh['main']->id, $p->id) < 2) {
                return;
            }
            app(ReturnService::class)->recordDamage($p->id, null, $this->wh['main']->id, 1, ['broken', 'water', 'other'][mt_rand(0, 2)] ?? 'broken', 'Dropped while unboxing', null, 'written_off', $this->u['manager']);
        });
    }

    private function purchaseReturn(): void
    {
        $this->tryDo('purchase return', function () {
            $po = Purchase::where('status', Purchase::RECEIVED)->where('created_at', '>=', now()->subDays(25))->with('items')->inRandomOrder()->first();
            $svc = app(PurchaseReturnService::class);
            if (! $po) {
                return;
            }
            $left = $svc->returnable($po);
            $it = $po->items->first(fn ($i) => ! ($this->products[$i->product_id]->track_serial ?? true) && ($left[$i->id] ?? 0) >= 2
                && app(StockService::class)->qtyIn($po->warehouse_id, $i->product_id) >= 2);
            if (! $it) {
                return;
            }
            $r = $svc->create($po, [['purchase_item_id' => $it->id, 'qty' => mt_rand(1, 2)]], 'Damaged in the box', mt_rand(0, 1) ? app(ChartOfAccounts::class)->get('cash')->id : null, $this->u['manager']);
            DemoRecord::tag($r);
        });
    }

    private function transfer(CarbonImmutable $d): void
    {
        $stock = app(StockService::class);
        $lines = [];
        foreach ($this->products->filter(fn ($p) => ! $p->track_serial && ! $p->vendor_id && ! $p->preorder)->shuffle()->take(6) as $p) {
            $have = $stock->qtyIn($this->wh['main']->id, $p->id);
            if ($have >= 8) {
                $lines[] = ['product_id' => $p->id, 'qty' => mt_rand(2, 5)];
            }
        }
        if (! $lines) {
            return;
        }
        $t = StockTransfer::create(['transfer_no' => StockTransfer::nextNumber(), 'from_warehouse_id' => $this->wh['main']->id, 'to_warehouse_id' => $this->wh['branch']->id,
            'transfer_date' => now()->toDateString(), 'status' => 'draft', 'note' => 'Monthly stock for the branch', 'created_by' => $this->u['manager']->id]);
        foreach ($lines as $l) {
            $t->items()->create($l);
        }
        $stock->sendTransfer($t);
        $this->later(1, 'transfer_in', $t->id);
    }

    private function stockCount(): void
    {
        $c = StockCount::create(['count_no' => 'SC-'.now()->format('ym'), 'warehouse_id' => $this->wh['branch']->id, 'count_date' => now()->toDateString(), 'status' => 'draft',
            'note' => 'Quarterly count', 'created_by' => $this->u['cashier3']->id]);
        $stock = app(StockService::class);
        $stock->loadCountItems($c);
        foreach ($c->items()->get() as $k => $it) {
            $off = ! ($this->products[$it->product_id]->track_serial ?? true) && $k % 17 === 3 && (float) $it->system_qty >= 1 ? -1 : 0;
            $it->update(['counted_qty' => (float) $it->system_qty + $off]);
        }
        $stock->completeCount($c->fresh());
    }

    private function expenses(CarbonImmutable $d): void
    {
        $cats = $this->stash['cats'] ??= ExpenseCategory::pluck('id', 'name')->all();
        $add = function (string $cat, float $amount, string $method, string $note, ?int $branchId = null) use ($cats) {
            $this->tryDo('expense', function () use ($cats, $cat, $amount, $method, $note, $branchId) {
                $e = Expense::create(['expense_category_id' => $cats[$cat] ?? reset($cats), 'expense_date' => now()->toDateString(), 'amount' => $amount, 'method' => $method,
                    'note' => $note, 'created_by' => $this->u['manager']->id] + ($branchId ? ['branch_id' => $branchId] : []));
                DemoRecord::tag($e);
            });
        };
        $this->at($d->setTime(13, 0));
        $day = (int) $d->format('j');
        $branchId = $this->wh['branch']->branch_id;
        if ($day === 5) {
            $add('Rent', 85000, 'bank', 'Showroom rent, Elephant Road');
            $add('Rent', 45000, 'bank', 'Shop rent, Multiplan Center', $branchId);
        }
        if ($day === 10) {
            $add('Utility Bills', mt_rand(9, 16) * 1000, 'bank', 'Electricity bill (DESCO)');
            $add('Utility Bills', mt_rand(4, 7) * 1000, 'cash', 'Electricity bill', $branchId);
            $add('Utility Bills', 3500, 'bkash', 'Internet (2 lines)');
        }
        if ($day === 3) {
            $add('Facebook Ads', mt_rand(15, 40) * 1000, 'card', 'Facebook & Instagram ads');
        }
        if (mt_rand(1, 100) <= 25) {
            $add('Packaging', mt_rand(5, 25) * 100, 'cash', 'Cartons, bubble wrap & tape');
        }
        if (mt_rand(1, 100) <= 20) {
            $add('Others', mt_rand(3, 15) * 100, 'cash', ['Tea & snacks for customers', 'Office stationery', 'Cleaning', 'Generator fuel'][mt_rand(0, 3)]);
        }
        if ($day === 25 && mt_rand(1, 100) <= 50) {
            $add('Product Photography', mt_rand(5, 12) * 1000, 'bkash', 'Photos & videos of new arrivals');
        }
    }

    private function monthStart(CarbonImmutable $d): void
    {
        $prev = $d->subMonth()->format('Y-m');
        // বেতন: আগের মাসের
        $this->at($d->setTime(11, 30));
        $this->tryDo('payroll', function () use ($prev) {
            $pay = app(PayrollService::class);
            $run = $pay->generate($prev, $this->admin);
            $pay->approve($run->fresh());
            $pay->pay($run->fresh(), app(ChartOfAccounts::class)->get('bank')->id);
            DemoRecord::tag($run);
        });
        // মাঝে মাঝে বেতনের অগ্রিম, ছুটি
        $emps = $this->stash['employees'];
        if (mt_rand(1, 100) <= 35) {
            $e = $emps[mt_rand(0, count($emps) - 1)];
            $this->tryDo('advance', fn () => app(HrService::class)->giveAdvance($e, 6000, 2000, app(ChartOfAccounts::class)->get('cash')->id, 'Family need', now()->toDateString(), $this->admin));
        }
        $types = LeaveType::where('days_per_year', '>', 0)->pluck('id')->all();
        foreach (array_rand($emps, 2) as $i) {
            $from = $d->addDays(mt_rand(5, 20));
            $this->tryDo('leave', function () use ($emps, $i, $types, $from) {
                $l = app(HrService::class)->requestLeave($emps[$i], $types[mt_rand(0, count($types) - 1)], $from->toDateString(), $from->addDays(mt_rand(0, 2))->toDateString(), ['Family program', 'Fever', 'Going home'][mt_rand(0, 2)]);
                app(HrService::class)->decideLeave($l, mt_rand(1, 100) <= 85, $this->admin);
            });
        }
        // কম্বো প্যাকেট বানানো
        $this->at($d->setTime(12, 30));
        foreach ($this->stash['kits'] as $kit) {
            $this->tryDo('production', fn () => app(Production::class)->make(['product_id' => $kit->id, 'qty' => 6, 'materials' => Production::materialsFor($kit->id, 6),
                'labour_cost' => 600, 'other_cost' => 300, 'paid_from' => 'cash', 'worker' => 'Demo Helper Babul',
                'warehouse_id' => $this->wh['main']->id, 'made_on' => now()->toDateString()], $this->u['manager']));
        }
        // গিফট কার্ড বিক্রি (কিছু পরে কাস্টমারের ওয়ালেটে)
        $this->at($d->setTime(14, 0));
        $this->tryDo('gift cards', function () {
            $cards = app(GiftCards::class)->issue(['amount' => [1000, 2000, 5000][mt_rand(0, 2)], 'count' => mt_rand(1, 3), 'is_paid' => true, 'payment_method' => 'cash',
                'note' => 'Sold at the counter', 'expires_at' => now()->addYear()->toDateString()], $this->u['manager']);
            foreach ($cards as $card) {
                DemoRecord::tag($card);
                if (mt_rand(1, 100) <= 70) {
                    $who = $this->pool[mt_rand(0, min(129, count($this->pool) - 1))];
                    if ($c = Customer::where('phone', $who['phone'])->first()) {
                        $this->later(mt_rand(3, 40), 'redeem', [$card->code, $c->id]);
                    }
                }
            }
        });
        // ভেন্ডরের আয়: হোল্ড শেষে হিসাব, তারপর পেমেন্ট
        $this->tryDo('vendors', function () {
            $vs = app(VendorService::class);
            $vs->settle(null, true);
            foreach ($this->stash['vendors'] as $v) {
                $amt = $vs->available($v->fresh());
                if ($amt >= 500) {
                    $po = $vs->requestPayout($v->fresh(), floor($amt));
                    $vs->payPayout($po, app(ChartOfAccounts::class)->get('bkash')->id, 'BK'.Str::upper(Str::random(8)), $this->admin);
                }
            }
        });
        // SR-এর মাসিক টার্গেট
        foreach (['sr1', 'sr2'] as $k) {
            $this->tryDo('target', fn () => app(FieldSales::class)->setTarget($this->u[$k], now()->format('Y-m'), mt_rand(15, 30) * 10000));
        }
        // মালিকের তোলা টাকা (প্রতি ৩ মাসে)
        if ((int) $d->format('n') % 3 === 0) {
            $coa = app(ChartOfAccounts::class);
            $this->tryDo('drawings', fn () => app(Ledger::class)->post(now(), [['account' => $coa->get('drawings'), 'debit' => 150000], ['account' => $coa->get('bank'), 'credit' => 150000]],
                ['narration' => 'Owner took money for family']));
        }
    }

    private function attendance(CarbonImmutable $d): void
    {
        $hr = app(HrService::class);
        if ($hr->isOff($d)) {
            return;
        }
        $statuses = array_merge(array_fill(0, 18, 'present'), ['late', 'late', 'half_day', 'absent']);
        foreach ($this->stash['employees'] as $e) {
            if (\App\Models\LeaveRequest::where('employee_id', $e->id)->where('status', 'approved')->where('from_date', '<=', $d->toDateString())->where('to_date', '>=', $d->toDateString())->exists()) {
                continue;
            }
            $st = $statuses[mt_rand(0, count($statuses) - 1)];
            $in = $st === 'late' ? '10:'.str_pad((string) mt_rand(10, 45), 2, '0', STR_PAD_LEFT) : '09:'.str_pad((string) mt_rand(30, 59), 2, '0', STR_PAD_LEFT);
            $this->tryDo('attendance', fn () => $hr->mark($e, $d->toDateString(), $st, $st === 'absent' ? null : $in, $st === 'absent' ? null : ($st === 'half_day' ? '14:30' : '20:45'), null, 'manual'));
        }
    }

    private function visitors(CarbonImmutable $d, float $f): void
    {
        $paths = ['/', '/', '/', '/category/laptops', '/category/monitors', '/category/pc-components', '/category/accessories', '/search?q=ssd', '/cart', '/checkout'];
        $slugs = $this->stash['slugs'] ??= $this->products->pluck('slug')->all();
        $rows = [];
        for ($k = 0, $n = (int) round(mt_rand(25, 60) * $f); $k < $n; $k++) {
            $vid = 'demo-'.substr(md5($this->day.'-'.$k.'-'.mt_rand()), 0, 30);
            $source = ['direct', 'facebook', 'google', 'facebook', 'google', 'youtube', 'whatsapp'][mt_rand(0, 6)];
            for ($v = 0, $pages = mt_rand(1, 5); $v < $pages; $v++) {
                $path = mt_rand(1, 100) <= 55 ? '/product/'.$slugs[mt_rand(0, count($slugs) - 1)] : $paths[mt_rand(0, count($paths) - 1)];
                $rows[] = ['visitor_id' => $vid, 'session_id' => $vid, 'path' => $path, 'page_type' => \App\Services\Analytics\VisitorTracker::pageType(parse_url($path, PHP_URL_PATH) ?: '/'),
                    'referrer_host' => $source === 'direct' ? null : $source.'.com', 'source' => $source, 'utm_campaign' => null,
                    'device' => mt_rand(1, 100) <= 72 ? 'mobile' : 'desktop', 'locale' => mt_rand(0, 1) ? 'bn' : 'en',
                    'created_at' => $d->setTime(mt_rand(8, 23), mt_rand(0, 59), mt_rand(0, 59))->toDateTimeString()];
            }
        }
        foreach ($this->landings as $lp) {
            DB::table('landing_page_visits')->insert(['landing_page_id' => $lp->id, 'date' => $d->toDateString(), 'visits' => (int) round(mt_rand(20, 120) * $f)]);
        }
        $rows = array_filter($rows, fn ($r) => $r['created_at'] <= $this->realNow->toDateTimeString());
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('page_views')->insert($chunk);
        }
    }

    // ---------- শেষে ----------
    private function finish(): void
    {
        [$products, $landings] = $this->stash['incomplete'];
        parent::incomplete($products, $landings);
        parent::fraudAndStats($this->stash['customers']);
        // নিউজলেটার
        foreach ($this->pool as $i => $p) {
            if ($i % 9 === 0) {
                \App\Models\NewsletterSubscriber::firstOrCreate(['email' => 'demo.subscriber'.$i.'@example.com'], ['locale' => mt_rand(0, 1) ? 'bn' : 'en']);
            }
        }
        // সব অর্ডার ডেমো চিহ্ন (আসল কুরিয়ারে কখনো যাবে না)
        foreach (Order::query()->pluck('id')->chunk(1000) as $ids) {
            DemoRecord::tag(Order::whereIn('id', $ids)->get(['id']));
        }
        DemoRecord::tag(ProductSerial::query()->get(['id']));
        $this->command?->info(sprintf('Showroom history: %d days, %d orders, %d purchases, %d customers, %d serials.',
            static::$days, Order::count(), Purchase::count(), Customer::count(), ProductSerial::count()));
    }
}

