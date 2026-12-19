<?php

namespace Tests\Feature;

use App\Filament\Pages\DueBook as DueBookPage;
use App\Jobs\SendDueReminder;
use App\Models\Customer;
use App\Models\DueInstalment;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Models\PosSession;
use App\Models\PosTerminal;
use App\Models\Product;
use App\Models\User;
use App\Services\Due\DueBook;
use App\Services\Inventory\StockService;
use App\Services\Pos\PosService;
use App\Services\Report\MisReport;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/** Due book মডিউল (মালিক 2026-12-20, plan.md §১৪.জ) — কোনো আসল SMS নয় */
class DueBookTest extends TestCase
{
    use RefreshDatabase;

    private User $mgr;

    private PosSession $session;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Carbon::setTestNow(Carbon::parse('2026-12-20 11:00:00'));
        $this->seed(RolesSeeder::class);
        Modules::save(['pos' => true]);
        $this->mgr = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $this->mgr->assignRole(User::ROLE_MANAGER);
        $counter = PosTerminal::create(['name' => 'Counter 1', 'warehouse_id' => app(StockService::class)->defaultWarehouse()->id]);
        $this->session = app(PosService::class)->openSession($counter, $this->mgr, 0);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** বাকিতে বিক্রি: দাম $price, নগদ $paid */
    private function dueSale(string $phone, string $name, float $price, float $paid, int $daysAgo = 0): Order
    {
        $p = Product::factory()->create(['price' => $price, 'stock' => 5]);
        $o = app(PosService::class)->checkout($this->session, ['items' => [['product_id' => $p->id, 'qty' => 1]], 'phone' => $phone, 'name' => $name,
            'payments' => $paid > 0 ? [['method' => 'cash', 'amount' => $paid]] : []], $this->mgr);
        if ($daysAgo) {
            $o->forceFill(['created_at' => now()->subDays($daysAgo)])->save();
        }

        return $o->fresh();
    }

    private function on(): void
    {
        Modules::save(['due_book' => true]);
    }

    public function test_page_needs_the_module_and_permission_and_lists_dues(): void
    {
        $karim = $this->dueSale('01811000222', 'Karim', 1200, 800);
        $rahim = $this->dueSale('01811000333', 'Rahim', 1500, 0, daysAgo: 45);
        $this->dueSale('01811000444', 'Paid Person', 500, 500);

        $this->actingAs($this->mgr)->get(DueBookPage::getUrl())->assertForbidden();
        $this->on();
        $this->actingAs($this->mgr)->get(DueBookPage::getUrl())->assertOk()->assertSee(['Due book', 'Total due', 'Instalments overdue']);

        $paid = Customer::where('phone', '01811000444')->first();
        Livewire::actingAs($this->mgr)->test(DueBookPage::class)
            ->assertCanSeeTableRecords([$karim->customer, $rahim->customer])->assertCanNotSeeTableRecords([$paid])
            ->assertSee(['৳ 1,900', '45 days'])
            ->sortTable('oldest')->assertCanSeeTableRecords([$rahim->customer, $karim->customer], inOrder: true)
            ->filterTable('age', '60')->assertCanSeeTableRecords([$rahim->customer])->assertCanNotSeeTableRecords([$karim->customer]);
        $this->assertSame(['customers' => 2, 'due' => 1900.0, 'collected_month' => 0.0, 'overdue' => 0], DueBook::totals());

        // অর্ডার স্টাফের Due book অনুমতি নেই
        $staff = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $staff->assignRole(User::ROLE_ORDER_STAFF);
        $this->actingAs($staff)->get(DueBookPage::getUrl())->assertForbidden();
        $this->assertSame('branch', \App\Sync\Tables::kind('due_instalments'));
    }

    public function test_collect_from_the_list_and_collection_report(): void
    {
        $this->on();
        $o = $this->dueSale('01811000222', 'Karim', 1200, 200);
        Livewire::actingAs($this->mgr)->test(DueBookPage::class)
            ->callTableAction('collect', $o->customer, ['amount' => 300, 'method' => 'cash'])->assertHasNoTableActionErrors();

        $this->assertEquals(700, $o->fresh()->posDue());
        $this->assertSame(1, $o->orderPayments()->where('is_due_collection', true)->count());
        $this->assertSame(300.0, DueBook::totals()['collected_month']);
        $r = (new MisReport(now()->toDateString(), now()->toDateString()))->run('customers', 'collections');
        $this->assertEquals(300, $r['total']['total']);
        $this->assertEquals(300, $r['rows'][0]['cash']);
    }

    public function test_instalments_follow_the_payments(): void
    {
        $this->on();
        $o = $this->dueSale('01811000222', 'Karim', 1300, 100); // বাকি ১২০০
        Livewire::actingAs($this->mgr)->test(DueBookPage::class)
            ->callTableAction('instalments', $o->customer, ['order_id' => $o->id, 'count' => 3, 'first' => '2026-12-20', 'every' => 30])
            ->assertHasNoTableActionErrors();
        $rows = DueInstalment::where('order_id', $o->id)->orderBy('seq')->get();
        $this->assertSame(['400.00', '400.00', '400.00'], $rows->pluck('amount')->all());
        $this->assertSame(['2026-12-20', '2027-01-20', '2027-02-20'], $rows->map(fn ($r) => $r->due_date->toDateString())->all());
        $this->assertSame(['due_today', 'upcoming', 'upcoming'], array_column(DueBook::plan($o->fresh()), 'state'));

        app(DueBook::class)->collect($o->customer, 500, 'cash', null, $this->mgr);
        $plan = DueBook::plan($o->fresh());
        $this->assertSame(['paid', 'partial', 'upcoming'], array_column($plan, 'state'));
        $this->assertEquals(300, $plan[1]['left']);

        Carbon::setTestNow(Carbon::parse('2027-01-25 11:00:00'));
        $this->assertSame('overdue', DueBook::plan($o->fresh())[1]['state']);
        $this->assertSame(1, DueBook::overdueInstalments()->count());
        $this->assertSame('overdue', DueBook::nextInstalment($o->customer)['state']);
        Livewire::actingAs($this->mgr)->test(DueBookPage::class)->filterTable('overdue', true)->assertCanSeeTableRecords([$o->customer])->assertSee('Overdue');

        // আগের তারিখ নয়, আর কিস্তি মুছে ফেলা যায়
        try {
            app(DueBook::class)->makePlan($o->fresh(), 2, '2027-01-01', 30, $this->mgr);
            $this->fail('Past date accepted');
        } catch (\RuntimeException) {
        }
        app(DueBook::class)->makePlan($o->fresh(), 0, '2027-01-25', 30, $this->mgr);
        $this->assertSame(0, DueInstalment::count());
    }

    public function test_sms_reminder_by_hand_and_automatically(): void
    {
        $this->on();
        $s = app(SettingsRepository::class);
        $karim = $this->dueSale('01811000222', 'Karim', 1200, 800);           // নতুন বাকি
        $rahim = $this->dueSale('01811000333', 'Rahim', 1500, 0, daysAgo: 45); // পুরনো বাকি

        // হাতে: queue sync → লগ
        Livewire::actingAs($this->mgr)->test(DueBookPage::class)->callTableAction('remind', $karim->customer);
        $log = NotificationLog::where('template_key', DueBook::TEMPLATE_KEY)->sole();
        $this->assertSame($karim->customer_id, $log->customer_id);
        $this->assertStringContainsString('Karim', $log->message);
        $this->assertStringContainsString('400', $log->message);

        // নিজে থেকে: বন্ধ থাকলে কিছু নয়
        Bus::fake([SendDueReminder::class]);
        $this->assertSame(0, app(DueBook::class)->runAuto());
        $s->set('due.auto_remind', '1');
        $this->assertSame(1, app(DueBook::class)->runAuto()); // শুধু ৩০ দিনের বেশি পুরনো (Rahim)
        Bus::assertDispatched(SendDueReminder::class, fn ($j) => $j->customerId === $rahim->customer_id && $j->kind === 'auto');

        // কিস্তির দিন এলে নতুন বাকিও; ৭ দিনের মধ্যে আবার নয়
        app(DueBook::class)->makePlan($karim, 2, now()->toDateString(), 30, $this->mgr);
        NotificationLog::create(['customer_id' => $rahim->customer_id, 'phone' => '01811000333', 'channel' => 'sms', 'template_key' => DueBook::TEMPLATE_KEY, 'message' => 'x', 'status' => 'sent']);
        $log->delete();
        $this->assertSame(1, app(DueBook::class)->runAuto());
        Bus::assertDispatched(SendDueReminder::class, fn ($j) => $j->customerId === $karim->customer_id);

        // Settings পপ-আপ
        Livewire::actingAs($this->mgr)->test(DueBookPage::class)
            ->callAction('settings', ['auto' => false, 'overdue_days' => 60, 'remind_every' => 10, 'message' => 'Dear {name}, due {due}.'])->assertHasNoActionErrors();
        $this->assertNull($s->get('due.auto_remind'));
        $this->assertSame('60', $s->get('due.overdue_days'));
        $this->assertSame('Dear Karim, due 400.', app(DueBook::class)->message($karim->customer->fresh()));
    }
}
