<?php

namespace Tests\Feature;

use App\Filament\Pages\Emi\EmiSettings;
use App\Filament\Resources\EmiPlanResource\Pages\CreateEmiPlan;
use App\Filament\Resources\EmiPlanResource\Pages\ListEmiPlans;
use App\Filament\Resources\EmiPlanResource\Pages\ViewEmiPlan;
use App\Jobs\SendShopSms;
use App\Models\Customer;
use App\Models\DueInstalment;
use App\Models\EmiFine;
use App\Models\EmiPlan;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Due\DueBook;
use App\Services\Emi\Emi;
use App\Services\Inventory\StockService;
use App\Services\Sales\StoreSales;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/** কিস্তিতে বিক্রি (মডিউল emi, plan.md §১৪.ঠ-১৪) */
class EmiTest extends TestCase
{
    use RefreshDatabase;

    private User $mgr;

    private Emi $emi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Modules::save(['emi' => true, 'due_book' => true, 'store_sales' => true, 'pos' => true, 'inventory' => true, 'accounting' => true]);
        $this->mgr = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $this->mgr->assignRole(User::ROLE_MANAGER);
        $this->actingAs($this->mgr, 'web');
        $this->emi = app(Emi::class);
    }

    private function bill(float $down = 4000, string $phone = '01711111111'): Order
    {
        $p = Product::factory()->create(['name' => 'Fridge', 'price' => 34000, 'sale_price' => null, 'cost_price' => 28000, 'stock' => 0]);
        app(StockService::class)->adjust($p->id, null, app(StockService::class)->defaultWarehouse()->id, 5);

        return app(StoreSales::class)->create(['phone' => $phone, 'name' => 'Karim', 'warehouse_id' => app(StockService::class)->defaultWarehouse()->id, 'items' => [['product_id' => $p->id, 'qty' => 1]],
            'sale_type' => $down > 0 ? 'cash' : 'credit', 'payments' => $down > 0 ? [['method' => 'cash', 'amount' => $down]] : []], $this->mgr);
    }

    private function plan(array $d = []): EmiPlan
    {
        return $this->emi->create($this->bill(), $d + ['months' => 6, 'first' => today()->addMonthNoOverflow()->toDateString(), 'late_fee' => 200, 'grace_days' => 5, 'customer_nid' => '1234567890'], $this->mgr);
    }

    public function test_plan_payment_and_close(): void
    {
        $p = $this->plan();
        $this->assertStringStartsWith('EMI-', $p->plan_no);
        $this->assertEquals([4000, 30000, 6], [$p->down_payment, $p->financed, $p->months]);
        $this->assertSame(6, DueInstalment::where('order_id', $p->order_id)->count());
        $this->assertNotSame('1234567890', DB::table('emi_plans')->value('customer_nid')); // encrypted
        $this->assertSame('1234567890', $p->fresh()->customer_nid);

        // Due book থেকে এই বিলের কিস্তি বদলানো যায় না
        try {
            app(DueBook::class)->makePlan($p->order, 0, today()->toDateString(), 30, $this->mgr);
            $this->fail();
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('EMI', $e->getMessage());
        }
        // একই বিলে দুবার নয়
        try {
            $this->emi->create($p->order, ['months' => 3, 'first' => today()->toDateString()], $this->mgr);
            $this->fail();
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('already', $e->getMessage());
        }

        $this->emi->pay($p, 5000, 'cash', null, $this->mgr);
        $s = $this->emi->status($p->fresh());
        $this->assertSame(['paid', 'upcoming'], [$s['rows'][0]['state'], $s['rows'][1]['state']]);
        $this->assertEquals(25000, $s['due']);
        $this->emi->pay($p->fresh(), 25000, 'cash', null, $this->mgr);
        $this->assertNotNull($p->fresh()->closed_at);
        $this->assertSame('paid', $p->fresh()->order->payment_status);
    }

    public function test_long_plan_and_wrong_input(): void
    {
        $p = $this->plan(['months' => 36]);
        $this->assertSame(36, DueInstalment::where('order_id', $p->order_id)->count());
        $this->assertEquals(30000, round((float) DueInstalment::where('order_id', $p->order_id)->sum('amount'), 2));
        foreach ([1, 37] as $m) {
            try {
                $this->emi->create($this->bill(0, '01722222222'), ['months' => $m, 'first' => today()->toDateString()], $this->mgr);
                $this->fail();
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('months', $e->getMessage());
            }
        }
        $this->assertSame(1, EmiPlan::count());
    }

    public function test_fines_reminders_and_collecting(): void
    {
        Queue::fake();
        $p = $this->plan();
        app(SettingsRepository::class)->set(Emi::REMIND, '1');

        // ৩ দিন আগে একবার SMS
        $this->travelTo(now()->addMonthNoOverflow()->subDays(3));
        $this->artisan('emi:run')->assertSuccessful();
        $this->artisan('emi:run')->assertSuccessful();
        Queue::assertPushed(SendShopSms::class, 1);
        Queue::assertPushed(SendShopSms::class, fn ($j) => $j->phone === '01711111111' && str_contains($j->message, '5,000'));

        // গ্রেসের ভেতরে জরিমানা নয়, পরে একবার
        $this->travel(7)->days(); // ৪ দিন দেরি
        $this->assertSame(0, $this->emi->daily()['fines']);
        $this->travel(3)->days(); // ৭ দিন দেরি
        $this->assertSame(1, $this->emi->daily()['fines']);
        $this->assertSame(0, $this->emi->daily()['fines']);
        $this->assertSame('late', $this->emi->status($p->fresh())['state']);

        // জরিমানা নেয়া = আলাদা বিল, কিস্তির বাকি বদলায় না
        $f = EmiFine::first();
        $this->emi->collectFine($f, 'cash', null, $this->mgr);
        $bill = $f->fresh()->order;
        $this->assertSame(['late_fee', 'paid'], [$bill->service_kind, $bill->payment_status]);
        $this->assertEquals(200, (float) $bill->total);
        $this->assertEquals(30000, $this->emi->status($p->fresh())['due']);
        try {
            $this->emi->waiveFine($f->fresh(), $this->mgr);
            $this->fail();
        } catch (RuntimeException) {
        }
        // জরিমানা নেয়া হলে চুক্তি মোছা যায় না
        $this->expectException(RuntimeException::class);
        $this->emi->cancel($p->fresh());
    }

    public function test_pages_papers_and_permission(): void
    {
        Storage::fake('local');
        $o = $this->bill();
        Livewire::test(CreateEmiPlan::class)->fillForm(['phone' => '01711111111'])->fillForm(['order_id' => $o->id, 'months' => 3, 'late_fee' => 100, 'grace_days' => 2, 'guarantor_name' => 'Rahim', 'guarantor_phone' => '01799999999',
            'photos' => [UploadedFile::fake()->image('nid.jpg', 300, 200)]])->call('create')->assertHasNoFormErrors();
        $p = EmiPlan::firstOrFail();
        $this->assertCount(1, $p->photos);
        Storage::disk('local')->assertExists($p->photos[0]);

        // বানানো path থাকে না
        $p->update(['photos' => [$p->photos[0], 'backups/db.sql.gz', 'emi/../x.env', '../.env']]);
        $this->assertCount(1, $p->fresh()->photos);

        Livewire::test(ListEmiPlans::class)->assertSee($p->plan_no)->call('nrSetCard', 'late')->assertDontSee($p->plan_no);
        EmiFine::create(['emi_plan_id' => $p->id, 'seq' => 1, 'amount' => 100]);
        Livewire::test(ViewEmiPlan::class, ['record' => $p->id])->assertSee('Rahim')->assertSee('Take fine')
            ->callAction('pay', ['amount' => 1000, 'method' => 'cash'])->assertHasNoActionErrors()
            ->callAction('waive', arguments: ['id' => EmiFine::value('id')])
            ->mountAction('editDetails')->tap(fn ($v) => $this->assertNotNull(collect($v->instance()->getFormUploadedFiles('mountedActionsData.0.photos'))->first()['url'] ?? null))
            ->setActionData(['guarantor_name' => 'Rahim Mia', 'late_fee' => 50, 'grace_days' => 1])->callMountedAction()->assertHasNoActionErrors();
        $this->assertSame('waived', EmiFine::value('status'));
        $this->assertEquals(29000, $o->fresh()->posDue());
        $this->assertSame('Rahim Mia', $p->fresh()->guarantor_name);
        $this->get(route('admin.emi.print', $p->id))->assertOk()->assertSee('EMI AGREEMENT')->assertSee('Rahim Mia');
        $this->get(route('admin.emi.file', [$p->id, 0]))->assertOk();
        $this->get(route('admin.emi.file', [$p->id, 5]))->assertNotFound();
        Livewire::test(EmiSettings::class)->fillForm(['emi__late_fee' => 300, 'emi__terms' => 'Pay in time'])->call('save')->assertHasNoFormErrors();
        $this->get(route('admin.emi.print', $p->id))->assertSee('Pay in time');

        $cashier = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $cashier->assignRole(User::ROLE_CASHIER);
        $this->actingAs($cashier, 'web');
        $this->get(route('admin.emi.file', [$p->id, 0]))->assertForbidden();
        $this->get('/admin/emi')->assertForbidden();

        $this->actingAs($this->mgr, 'web');
        $file = $p->fresh()->photos[0];
        Livewire::test(ViewEmiPlan::class, ['record' => $p->id])->callAction('cancelEmi');
        $this->assertSame([0, 0], [EmiPlan::count(), DueInstalment::count()]);
        Storage::disk('local')->assertMissing($file);
        $this->assertEquals(29000, $o->fresh()->posDue()); // বাকি যেমন ছিল
    }
}
