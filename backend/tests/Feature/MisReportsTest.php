<?php

namespace Tests\Feature;

use App\Filament\Pages\MisReports;
use App\Models\PosTerminal;
use App\Models\Product;
use App\Models\User;
use App\Services\Inventory\StockService;
use App\Services\Pos\PosService;
use App\Services\Report\MisReport;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** MIS রিপোর্ট (মালিকের অনুমোদিত তালিকা, 2026-12-03) */
class MisReportsTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Modules::save(['pos' => true]);
        $this->cashier = $this->user(User::ROLE_CASHIER, 'Rafi Cashier');
        $this->manager = $this->user(User::ROLE_MANAGER, 'Mina Manager');

        // আসল POS প্রক্রিয়ায় বিক্রি: ক্যাশিয়ার ২টা নগদে, ম্যানেজার ১টা আংশিক বাকিতে
        $p = Product::factory()->create(['name' => 'Miniket Rice', 'price' => 500, 'cost_price' => 300, 'stock' => 10]);
        $pos = app(PosService::class);
        $counter = PosTerminal::create(['name' => 'Counter 1', 'warehouse_id' => app(StockService::class)->defaultWarehouse()->id]);
        $s = $pos->openSession($counter, $this->cashier, 0);
        $pos->checkout($s, ['items' => [['product_id' => $p->id, 'qty' => 2]], 'payments' => [['method' => 'cash', 'amount' => 1000]]], $this->cashier);
        $wh = app(StockService::class)->defaultWarehouse()->id;
        $s2 = $pos->openSession(PosTerminal::create(['name' => 'Counter 2', 'warehouse_id' => $wh]), $this->manager, 0);
        $pos->checkout($s2, ['items' => [['product_id' => $p->id, 'qty' => 1]], 'phone' => '01811000222', 'name' => 'Karim',
            'payments' => [['method' => 'cash', 'amount' => 200]]], $this->manager);
    }

    private function user(string $role, string $name): User
    {
        $u = User::factory()->create(['type' => User::TYPE_ADMIN, 'name' => $name]);
        $u->assignRole($role);

        return $u;
    }

    public function test_numbers_match_the_sales(): void
    {
        $r = new MisReport;

        $daily = $r->run('sales', 'daily');
        $this->assertEquals(1500, $daily['total']['pos']);
        $this->assertEquals(2, $daily['total']['pos_n']);

        $cat = $r->run('sales', 'category');
        $this->assertEquals(600, $cat['total']['profit']);
        $this->assertEquals(40, $cat['total']['margin']);

        $cashiers = collect($r->run('sales', 'cashier')['rows'])->keyBy('cashier');
        $this->assertEquals(1000, $cashiers['Rafi Cashier']['sales']);
        $this->assertEquals(500, $cashiers['Mina Manager']['sales']);

        $pay = collect($r->run('sales', 'payment')['rows'])->firstWhere('method', 'Cash');
        $this->assertEquals(1200, $pay['amount']);

        $dues = $r->run('customers', 'dues');
        $this->assertSame('Karim', $dues['rows'][0]['customer']);
        $this->assertEquals(300, $dues['rows'][0]['b30']);

        $profit = $r->run('money', 'profit');
        $this->assertEquals(600, $profit['total']['net']);
        $this->assertEquals(1200, $r->run('money', 'cash')['total']['sales']);

        $move = $r->run('stock', 'movement')['rows'][0];
        $this->assertEquals(3, $move['sold']);
        $this->assertEquals(7 * 300, $r->run('stock', 'valuation')['total']['cost']);

        $sum = collect($r->run('summary', 'overview')['cards'])->keyBy(0);
        $this->assertEquals(1500, $sum['Sales'][1]);
        $this->assertEquals(300, $sum['Customer dues'][1]);

        // ক্যাশিয়ার: শুধু নিজের বিল
        $own = new MisReport(null, null, $this->cashier->id);
        $this->assertSame(['Rafi Cashier'], array_column($own->run('sales', 'cashier')['rows'], 'cashier'));
        $this->assertEquals(1000, $own->run('money', 'cash')['total']['sales']);
    }

    public function test_every_report_opens_for_shareholder_and_order_staff_is_blocked(): void
    {
        $holder = $this->user(User::ROLE_SHAREHOLDER, 'Share Holder');
        foreach (MisReport::CATALOG as $cat => [, , $list]) {
            foreach (array_keys($list) as $slug) {
                $this->actingAs($holder)->get(MisReports::getUrl(['cat' => $cat, 'r' => $slug]))->assertOk()
                    ->assertSee(MisReport::title($cat, $slug))->assertSee('nr-mis-print-head', false);
            }
        }
        $this->actingAs($holder)->get('/admin')->assertSee('MIS Reports');

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->user(User::ROLE_ORDER_STAFF, 'Order Staff'))->get(MisReports::getUrl())->assertForbidden();
    }

    public function test_cashier_gets_only_own_sales_reports(): void
    {
        $this->actingAs($this->cashier);
        // স্টক রিপোর্ট চাইলে নিজের বিক্রির রিপোর্টে চলে যায়
        $html = $this->get(MisReports::getUrl(['cat' => 'stock', 'r' => 'valuation']))->assertOk()->getContent();
        $this->assertStringNotContainsString('Stock valuation', $html);
        $this->assertStringContainsString('Daily sales', $html);

        Livewire::test(MisReports::class, ['cat' => 'sales', 'r' => 'cashier'])
            ->assertSee('Rafi Cashier')->assertDontSee('Mina Manager')->assertDontSee('Stock');
        $this->get('/admin/orders')->assertForbidden(); // বাকি অ্যাডমিন বন্ধ (রোলের পার্মিশন)
    }

    public function test_csv_and_excel_downloads(): void
    {
        $this->actingAs($this->manager);
        Livewire::test(MisReports::class)->set('cat', 'sales')->set('r', 'product')
            ->callAction('csv')->assertFileDownloaded('mis-sales-product-'.now()->startOfMonth()->toDateString().'-to-'.now()->toDateString().'.csv');
        Livewire::test(MisReports::class)->set('cat', 'sales')->set('r', 'product')
            ->callAction('xlsx')->assertFileDownloaded('mis-sales-product-'.now()->startOfMonth()->toDateString().'-to-'.now()->toDateString().'.xlsx');

        $bin = \App\Support\SimpleXlsx::build(MisReport::matrix((new MisReport)->run('sales', 'product')), 'Sales by product');
        $tmp = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($tmp, $bin);
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($tmp) === true);
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('Miniket Rice', $sheet);
        $this->assertStringContainsString('<v>1500</v>', $sheet);
        $zip->close();
        @unlink($tmp);
    }

    public function test_a4_print_page_for_pdf(): void
    {
        $url = fn (array $q) => route('admin.mis.print', $q + ['from' => now()->startOfMonth()->toDateString(), 'to' => now()->toDateString()]);

        // লগইন ছাড়া ঢোকা যায় না
        $this->get($url(['cat' => 'sales', 'r' => 'product']))->assertRedirect();

        $this->actingAs($this->manager);
        $this->get($url(['cat' => 'sales', 'r' => 'product', 'auto' => 1]))->assertOk()
            ->assertSee('size: A4 portrait', false)->assertSee('Sales by product')->assertSee('Miniket Rice')
            ->assertSee('Prepared by')->assertSee('window.print()', false);
        // কলাম বেশি হলে landscape
        $this->get($url(['cat' => 'money', 'r' => 'profit']))->assertOk()->assertSee('size: A4 landscape', false);
        $this->get($url(['cat' => 'nope', 'r' => 'x']))->assertNotFound();
        $this->get(route('admin.mis.print', ['cat' => 'sales', 'r' => 'product', 'from' => 'bad']))->assertOk(); // ভুল তারিখ হলে চলতি মাস

        // ক্যাশিয়ার: শুধু নিজের বিক্রি, অন্য রিপোর্ট বন্ধ
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->cashier);
        $this->get($url(['cat' => 'sales', 'r' => 'cashier']))->assertOk()->assertSee('Rafi Cashier')->assertDontSee('Mina Manager');
        $this->get($url(['cat' => 'stock', 'r' => 'valuation']))->assertNotFound();

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->user(User::ROLE_ORDER_STAFF, 'Order Staff'));
        $this->get($url(['cat' => 'sales', 'r' => 'product']))->assertForbidden();
    }
}
