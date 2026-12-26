<?php

namespace Tests\Feature;

use App\Filament\Resources\RepairJobResource\Pages\CreateRepairJob;
use App\Filament\Resources\RepairJobResource\Pages\EditRepairJob;
use App\Filament\Resources\RepairJobResource\Pages\ListRepairJobs;
use App\Filament\Resources\RepairJobResource\Pages\ViewRepairJob;
use App\Jobs\SendRepairSms;
use App\Models\Account;
use App\Models\Customer;
use App\Models\JournalLine;
use App\Models\Order;
use App\Models\Product;
use App\Models\RepairJob;
use App\Models\User;
use App\Services\Inventory\StockService;
use App\Services\Pos\PosService;
use App\Services\Repair\Repairs;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/** Repair / Service center (মডিউল repairs, plan.md §১৪.ট-৭) */
class RepairTest extends TestCase
{
    use RefreshDatabase;

    private User $mgr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Modules::save(['repairs' => true, 'accounting' => true, 'pos' => true, 'due_book' => true]);
        $this->mgr = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $this->mgr->assignRole(User::ROLE_MANAGER);
        $this->actingAs($this->mgr, 'web');
    }

    private function part(float $stock = 5): Product
    {
        $p = Product::factory()->create(['name' => 'Phone Display', 'price' => 1500, 'sale_price' => null, 'cost_price' => 900, 'stock' => 0]);
        $s = app(StockService::class);
        $s->move($p->id, null, $s->defaultWarehouse()->id, $stock, 'opening');

        return $p;
    }

    private function job(array $extra = []): RepairJob
    {
        return app(Repairs::class)->save(null, $extra + ['phone' => '01811000333', 'name' => 'Hasan', 'device_type' => 'Phone', 'brand' => 'Samsung', 'model' => 'A52', 'problem' => 'Broken display'], $this->mgr);
    }

    private function balance(string $key): float
    {
        $id = Account::where('system_key', $key)->value('id');

        return round((float) JournalLine::where('account_id', $id)->sum('debit') - (float) JournalLine::where('account_id', $id)->sum('credit'), 2);
    }

    public function test_full_job_from_slip_to_bill_with_due(): void
    {
        Queue::fake();
        $p = $this->part();
        Livewire::test(CreateRepairJob::class)
            ->fillForm(['phone' => '01811000333', 'name' => 'Hasan', 'device_type' => 'Phone', 'brand' => 'Samsung', 'model' => 'A52', 'problem' => 'Broken display', 'estimate' => 2500, 'advance' => 500, 'advance_method' => 'bkash'])
            ->call('create')->assertHasNoFormErrors();
        $j = RepairJob::sole();
        $this->assertSame(['JC-00001', 'received'], [$j->job_no, $j->status]);
        $this->assertEquals([500, 500, -500], [$j->advance(), $this->balance('bkash'), $this->balance('customer_advance')]);

        $v = Livewire::test(ViewRepairJob::class, ['record' => $j->getKey()])->assertOk()->assertSee('Broken display')
            ->callAction('part', ['item' => (string) $p->id, 'qty' => 1])->assertHasNoActionErrors();
        $this->assertEquals(4, $p->fresh()->stock);
        $v->callAction('status', ['status' => 'ready', 'sms' => true])->assertHasNoActionErrors();
        Queue::assertPushed(SendRepairSms::class, fn ($job) => str_contains($job->message, 'is ready. To pay: Tk 1,000.') && str_contains($job->message, '/job/'.$j->token));

        $this->get('/job/'.$j->token)->assertOk()->assertSee('Ready — please collect it')->assertDontSee('01811000333');
        $this->get('/repair')->assertOk();
        $this->post('/repair', ['job' => '1', 'phone' => '01811000333'])->assertRedirect('/job/'.$j->token);
        $this->post('/repair', ['job' => 'JC-00001', 'phone' => '01811000334'])->assertRedirect('/repair')->assertSessionHasErrors('job');

        // বিল: ১৫০০ + ১০০০ − ১০০ = ২৪০০; অগ্রিম ৫০০, এখন ১৪০০, বাকি ৫০০
        $v->callAction('deliver', ['service_charge' => 1000, 'discount' => 100, 'paid' => 1400, 'method' => 'cash'])->assertHasNoActionErrors();
        $o = Order::sole();
        $this->assertSame([Order::SOURCE_STORE, Order::DELIVERED, 'partial'], [$o->source, $o->status, $o->payment_status]);
        $this->assertEquals([2400, 500, 4], [$o->total, $o->posDue(), $p->fresh()->stock]);
        $this->assertEquals(4, app(StockService::class)->qtyIn($j->warehouse_id, $p->id));
        $this->assertEquals(500, PosService::customerDue(Customer::where('phone', '01811000333')->sole()));
        // হিসাব: অগ্রিম শূন্য, পাওনা ৫০০, সার্ভিস আলাদা আয়
        $this->assertEquals([0, 500, 1400, -1000, -1500, 900], [$this->balance('customer_advance'), $this->balance('customer_receivable'), $this->balance('cash'),
            $this->balance('repair_income'), $this->balance('sales'), $this->balance('cogs')]);

        $this->get(route('admin.repairs.slip', $j->id))->assertOk()->assertSee('REPAIR JOB CARD')->assertSee($j->publicUrl());
        $this->get(route('admin.repairs.bill', $j->id))->assertOk()->assertSee('Service charge')->assertSee('2,400.00');
        $this->get('/admin/repair-jobs/'.$j->id)->assertOk()->assertSee($o->order_no);
        Livewire::test(ListRepairJobs::class)->assertOk()->assertSee('JC-00001');
        $this->expectException(RuntimeException::class);
        app(Repairs::class)->deliver($j, ['service_charge' => 1], $this->mgr); // দ্বিতীয়বার বিল নয়
    }

    public function test_cancel_returns_parts_and_advance(): void
    {
        $p = $this->part(2);
        $svc = app(Repairs::class);
        $j = $this->job(['advance' => 300]);
        $svc->addPart($j, ['product_id' => $p->id, 'variant_id' => null, 'qty' => 2], $this->mgr);
        try {
            $svc->addPart($j, ['product_id' => $p->id, 'variant_id' => null, 'qty' => 1], $this->mgr);
            $this->fail('স্টকের বেশি নয়');
        } catch (RuntimeException) {
        }
        Livewire::test(ViewRepairJob::class, ['record' => $j->getKey()])->call('removePart', $j->parts()->first()->id);
        $this->assertEquals(2, $p->fresh()->stock);
        $svc->addPart($j, ['product_id' => $p->id, 'variant_id' => null, 'qty' => 1], $this->mgr);
        $svc->cancel($j, 'Customer changed mind', 'cash', $this->mgr);
        $this->assertEquals([2, 0, 0, 'cancelled'], [$p->fresh()->stock, $this->balance('cash'), $this->balance('customer_advance'), $j->fresh()->status]);
        $this->assertSame(0, Order::count());
        $this->get('/job/'.$j->token)->assertOk()->assertSee('Cancelled');
    }

    public function test_warranty_job_free_and_extra_advance_goes_back(): void
    {
        $svc = app(Repairs::class);
        $free = $svc->deliver($this->job(['in_warranty' => true]), ['service_charge' => 0], $this->mgr);
        $this->assertSame(['delivered', null], [$free->status, $free->order_id]);

        $j = $this->job(['advance' => 500]);
        Livewire::test(EditRepairJob::class, ['record' => $j->getKey()])->fillForm(['estimate' => 300])->call('save')->assertHasNoFormErrors();
        $j = $svc->deliver($j, ['service_charge' => 300, 'method' => 'cash'], $this->mgr);
        $this->assertEquals([300, 'paid', 0], [$j->order->total, $j->order->payment_status, $j->order->posDue()]);
        $this->assertEquals([300, 0, 0], [$this->balance('cash'), $this->balance('customer_advance'), $this->balance('customer_receivable')]);

        Modules::save(['repairs' => false]);
        $this->get('/job/'.$j->token)->assertNotFound();
        $this->get('/repair')->assertNotFound();
        $this->get('/admin/repair-jobs')->assertForbidden();
    }
}
