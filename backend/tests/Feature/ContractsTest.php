<?php

namespace Tests\Feature;

use App\Filament\Resources\ContractResource\Pages\CreateContract;
use App\Filament\Resources\ContractResource\Pages\EditContract;
use App\Filament\Resources\ContractResource\Pages\ListContracts;
use App\Filament\Resources\ContractResource\Pages\ViewContract;
use App\Jobs\SendShopSms;
use App\Models\Account;
use App\Models\Contract;
use App\Models\ContractBill;
use App\Models\Customer;
use App\Models\JournalLine;
use App\Models\Order;
use App\Models\RepairJob;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Contracts\Contracts;
use App\Services\Garage\Garage;
use App\Services\Pos\PosService;
use App\Support\Modules;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/** সার্ভিস চুক্তি ও মাসিক বিল (মডিউল contracts, plan.md §১৪.ঠ ১০) */
class ContractsTest extends TestCase
{
    use RefreshDatabase;

    private User $mgr;
    private Contracts $svc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-01-10 09:00'));
        $this->seed(RolesSeeder::class);
        Modules::save(['contracts' => true, 'repairs' => true, 'garage' => true, 'accounting' => true, 'pos' => true, 'due_book' => true]);
        $this->mgr = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $this->mgr->assignRole(User::ROLE_MANAGER);
        $this->actingAs($this->mgr, 'web');
        $this->svc = app(Contracts::class);
        Queue::fake();
    }

    private function balance(string $key): float
    {
        $id = Account::where('system_key', $key)->value('id');

        return round((float) JournalLine::where('account_id', $id)->sum('debit') - (float) JournalLine::where('account_id', $id)->sum('credit'), 2);
    }

    private function make(array $d = []): Contract
    {
        return $this->svc->save(null, $d + ['phone' => '01811000333', 'name' => 'ABC Ltd', 'title' => 'AC service', 'kind' => 'fixed', 'amount' => 2000, 'every_months' => 1, 'bill_day' => 10, 'starts_on' => '2027-01-10'], $this->mgr);
    }

    public function test_monthly_bill_comes_by_itself_and_goes_to_the_due_book(): void
    {
        Livewire::test(CreateContract::class)->fillForm(['phone' => '01811000333', 'name' => 'ABC Ltd', 'kind' => 'fixed', 'title' => 'AC service', 'amount' => 2000, 'every_months' => 1, 'starts_on' => '2027-01-10', 'bill_day' => 10, 'ends_on' => '2027-03-31', 'sms_bill' => true])
            ->call('create')->assertHasNoFormErrors();
        $c = Contract::sole();
        $this->artisan('contracts:bill')->assertSuccessful();
        $this->artisan('contracts:bill')->assertSuccessful(); // দুবার চললেও একটাই
        $o = Order::sole();
        $this->assertEquals(['contract', 2000, 'unpaid', Order::DELIVERED], [$o->service_kind, $o->total, $o->payment_status, $o->status]);
        $this->assertStringContainsString('10 Jan 2027 – 9 Feb 2027', $o->items->first()->product_name);
        $this->assertEquals([-2000, 2000, 0], [$this->balance('service_income'), $this->balance('customer_receivable'), $this->balance('sales')]);
        $this->assertEquals(2000, PosService::customerDue(Customer::sole()));
        Queue::assertPushed(SendShopSms::class, 1);

        Livewire::test(ViewContract::class, ['record' => $c->id])->assertOk()->assertSee('CB-00001')->callAction('pay', ['amount' => 1500, 'method' => 'cash'], ['id' => ContractBill::sole()->id])->assertHasNoActionErrors();
        $this->assertEquals([500, 1500], [ContractBill::sole()->due(), $this->balance('cash')]);
        $this->get(route('admin.contracts.bill', ContractBill::sole()->id))->assertOk()->assertSee('CB-00001')->assertSee('500.00');
        $this->get(route('admin.contracts.print', $c->id))->assertOk()->assertSee('SERVICE CONTRACT');
        Livewire::test(ListContracts::class)->assertOk()->assertSee('CT-00001');

        // cron দুমাস বন্ধ: বাদ পড়া দুটো বিলই, তারপর মেয়াদ শেষ
        $this->travelTo(CarbonImmutable::parse('2027-04-02 09:00'));
        $this->assertSame(2, $this->svc->run());
        $this->assertSame([3, 'ended', null], [$c->bills()->count(), $c->fresh()->status, $c->fresh()->next_bill_on]);
        $this->assertStringContainsString('10 Mar 2027 – 31 Mar 2027', Order::latest('id')->first()->items->first()->product_name);
    }

    public function test_old_contract_does_not_bill_the_past_unless_asked(): void
    {
        $c = $this->make(['starts_on' => '2026-10-01', 'bill_day' => 1]);
        $this->assertSame('2027-02-01', $c->next_bill_on->toDateString());
        $d = $this->make(['starts_on' => '2026-10-01', 'bill_day' => 1, 'every_months' => 3, 'backfill' => true]);
        $this->assertSame('2026-10-01', $d->next_bill_on->toDateString());
        $this->assertSame(2, $this->svc->run()); // অক্টোবর আর জানুয়ারি
        $this->assertSame('2027-04-01', $d->fresh()->next_bill_on->toDateString());
        // বন্ধ রাখা সময়ের বিল নয়
        $this->svc->setStatus($d->fresh(), 'paused');
        $this->travelTo(CarbonImmutable::parse('2027-08-15 09:00'));
        $this->svc->run();
        $this->assertSame(2, $d->bills()->count());
        $this->svc->setStatus($d->fresh(), 'active');
        $this->assertSame('2027-10-01', $d->fresh()->next_bill_on->toDateString());
        Livewire::test(EditContract::class, ['record' => $d->id])->fillForm(['amount' => 2500])->call('save')->assertHasNoFormErrors();
        $this->assertEquals([2500, '2027-10-01'], [$d->fresh()->amount, $d->fresh()->next_bill_on->toDateString()]);
    }

    public function test_warning_once_before_the_end(): void
    {
        $c = $this->make(['ends_on' => '2027-02-05', 'bill_day' => 28]);
        $this->svc->run();
        $this->svc->run();
        Queue::assertPushed(\Illuminate\Notifications\SendQueuedNotifications::class, 1);
        $this->assertTrue($c->fresh()->endingSoon());
    }

    public function test_company_vehicles_on_one_monthly_bill(): void
    {
        $v = Vehicle::create(['plate' => 'Dhaka Metro Ga 12-3456', 'kind' => 'car']);
        $c = $this->make(['kind' => 'garage', 'title' => 'Company cars', 'bill_day' => 1, 'vehicle_ids' => [$v->id]]);
        try {
            $this->make(['kind' => 'garage', 'title' => 'Other', 'vehicle_ids' => [$v->id]]);
            $this->fail('এক গাড়ি দুই চুক্তিতে নয়');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('another contract', $e->getMessage());
        }
        $g = app(Garage::class);
        $staff = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $staff->assignRole(User::ROLE_ORDER_STAFF); // বাকিতে ছাড়ার অনুমতি নেই
        $card = function (string $day, float $price) use ($g, $staff): RepairJob {
            $this->travelTo(CarbonImmutable::parse($day.' 11:00'));
            $j = $g->open(['plate' => 'Dhaka Metro Ga 12-3456', 'phone' => '01911222333', 'name' => 'Driver Karim', 'problem' => 'Service'], $staff);
            $w = $g->saveWork($j, null, ['name' => 'Service', 'price' => $price], $staff);
            $g->recordApproval($j, 'phone', 'Manager', null, $staff);
            $g->setWork($w, 'done', $staff);
            $g->finalCheck($j, $g->checklist(), false, $staff);

            return $g->bill($j->refresh(), ['paid' => 0, 'method' => 'cash'], $staff);
        };
        $a = $card('2027-01-12', 1000);
        $this->assertSame(['GP-000001', 'ABC Ltd', '01811000333'], [$a->card->gate_pass_no, $a->order->name, $a->order->phone]);
        $this->assertSame('ABC Ltd', $v->fresh()->customer->name); // চালক আনলেও মালিক কোম্পানি
        $card('2027-01-20', 500);
        $income = $this->balance('repair_income');
        $this->travelTo(CarbonImmutable::parse('2027-02-01 07:00'));
        $this->assertSame(1, $this->svc->run());
        $b = ContractBill::sole();
        $this->assertEquals([1500, 2, 1500, '2027-01-31'], [$b->amount, count($b->order_ids), $b->due(), $b->period_to->toDateString()]);
        $this->assertEquals([$income, 2], [$this->balance('repair_income'), Order::count()]); // তালিকার বিলে নতুন আয় নয়
        $this->svc->pay($b, 1200, 'bkash', 'TX1', $this->mgr);
        $this->assertSame(['paid', 'partial'], $b->orders()->pluck('payment_status')->all()); // পুরনোটা আগে
        $this->get(route('admin.contracts.bill', $b->id))->assertOk()->assertSee('GA 12-3456')->assertSee('300.00');

        $card('2027-02-03', 700);
        Livewire::test(ViewContract::class, ['record' => $c->id])->assertOk()->callAction('billNow')->assertHasNoActionErrors();
        $this->assertSame([2, '2027-03-01'], [$c->bills()->count(), $c->fresh()->next_bill_on->toDateString()]);
        $this->assertNull($this->svc->billNext($c->fresh(), $this->mgr, true)); // একই কার্ড দুবার নয়
        $this->travelTo(CarbonImmutable::parse('2027-03-01 07:00'));
        $this->assertSame(0, $this->svc->run()); // নতুন কার্ড নেই, খালি বিল নয়
        $this->assertSame('2027-04-01', $c->fresh()->next_bill_on->toDateString());

        Modules::save(['contracts' => false]);
        $this->get('/admin/contracts')->assertForbidden();
        $this->get(route('admin.contracts.bill', $b->id))->assertForbidden();
    }
}
