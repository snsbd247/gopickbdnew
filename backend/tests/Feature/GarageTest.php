<?php

namespace Tests\Feature;

use App\Filament\Pages\Garage\GarageReport;
use App\Filament\Pages\Garage\GarageSettings;
use App\Filament\Pages\Garage\MyWork;
use App\Filament\Pages\Garage\WorkBoard;
use App\Filament\Resources\GarageJobResource\Pages\CreateGarageJob;
use App\Filament\Resources\GarageJobResource\Pages\ListGarageJobs;
use App\Filament\Resources\GarageJobResource\Pages\ViewGarageJob;
use App\Filament\Resources\GaragePackageResource\Pages\ManageGaragePackages;
use App\Filament\Resources\GarageServiceResource\Pages\ManageGarageServices;
use App\Filament\Resources\RepairJobResource\Pages\ListRepairJobs;
use App\Filament\Resources\VehicleResource\Pages\CreateVehicle;
use App\Filament\Resources\VehicleResource\Pages\EditVehicle;
use App\Filament\Resources\VehicleResource\Pages\ListVehicles;
use App\Filament\Resources\VehicleResource\Pages\ViewVehicle;
use App\Jobs\SendGarageSms;
use App\Jobs\SendRepairSms;
use App\Models\Account;
use App\Models\GarageCard;
use App\Models\GaragePackage;
use App\Models\GaragePhoto;
use App\Models\GarageService;
use App\Models\GarageWork;
use App\Models\JournalLine;
use App\Models\Order;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\RepairJob;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleReminder;
use App\Services\Garage\Fitment;
use App\Services\Garage\Garage;
use App\Services\Garage\Reminders;
use App\Services\Inventory\StockService;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/** গাড়ির গ্যারেজ (মডিউল garage, plan.md §১৪.ঠ ৫, ৬, ১২) */
class GarageTest extends TestCase
{
    use RefreshDatabase;

    private User $mgr;
    private Garage $g;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Modules::save(['repairs' => true, 'garage' => true, 'accounting' => true, 'pos' => true, 'due_book' => true, 'purchases' => true, 'hrm' => true]);
        $this->mgr = $this->staff(User::ROLE_MANAGER);
        $this->actingAs($this->mgr, 'web');
        $this->g = app(Garage::class);
        Queue::fake();
    }

    private function staff(string $role): User
    {
        $u = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $u->assignRole($role);

        return $u;
    }

    private function part(float $stock = 5, string $name = 'Oil filter'): Product
    {
        $p = Product::factory()->create(['name' => $name, 'price' => 600, 'sale_price' => null, 'cost_price' => 400, 'stock' => 0]);
        $s = app(StockService::class);
        $s->move($p->id, null, $s->defaultWarehouse()->id, $stock, 'opening');

        return $p;
    }

    private function open(array $d = []): RepairJob
    {
        return $this->g->open($d + ['plate' => 'Dhaka Metro Ga 12-3456', 'phone' => '01811000333', 'name' => 'Rahim', 'problem' => 'Brake noise', 'brand' => 'Toyota', 'model' => 'Axio', 'year' => 2015], $this->mgr);
    }

    /** অনুমতি পাওয়া কার্ড: একটা কাজ */
    private function approved(float $price = 1000, array $d = [], ?User $mechanic = null): RepairJob
    {
        $j = $this->open($d);
        $this->g->saveWork($j, null, ['name' => 'Brake service', 'price' => $price, 'mechanic_id' => $mechanic?->id], $this->mgr);
        $this->g->recordApproval($j, 'phone', 'Rahim', null, $this->mgr);

        return $j->refresh();
    }

    private function ready(RepairJob $j): RepairJob
    {
        foreach ($j->works as $w) {
            $this->g->setWork($w, 'done', $this->mgr);
        }
        $this->g->finalCheck($j, $this->g->checklist(), false, $this->mgr);

        return $j->refresh();
    }

    private function fails(callable $fn, string $text): void
    {
        try {
            $fn();
        } catch (RuntimeException $e) {
            $this->assertStringContainsString($text, $e->getMessage());

            return;
        }
        $this->fail('Should fail: '.$text);
    }

    private function balance(string $key): float
    {
        $id = Account::where('system_key', $key)->value('id');

        return round((float) JournalLine::where('account_id', $id)->sum('debit') - (float) JournalLine::where('account_id', $id)->sum('credit'), 2);
    }

    public function test_job_card_first_then_the_whole_flow_from_the_screen(): void
    {
        $oil = $this->part();
        $mech = $this->staff(User::ROLE_MECHANIC);
        // কার্ড খুলতে লাগে শুধু নম্বর, মোবাইল আর সমস্যা
        Livewire::test(CreateGarageJob::class)->fillForm(['plate' => 'dhaka metro-ga 12 3456', 'phone' => '01811000333', 'problem' => 'Brake noise'])->call('create')->assertHasNoFormErrors();
        $j = RepairJob::sole();
        $this->assertSame('received', $j->status);
        $v = Livewire::test(ViewGarageJob::class, ['record' => $j->id])->assertOk()->assertSee('Brake noise');
        $v->callAction('checkIn', ['km_in' => 45000, 'fuel' => 4, 'items' => ['Spare wheel']])->assertHasNoActionErrors();
        $v->callAction('inspection', ['text' => 'Front pads worn'])->assertHasNoActionErrors();
        $this->assertSame([45000, 'diagnosing', 45000], [$j->card()->first()->km_in, $j->fresh()->status, Vehicle::sole()->last_km]);

        $svc = GarageService::create(['name' => 'Brake service', 'price' => 1200, 'is_active' => true]);
        $v->callAction('addWork', ['garage_service_id' => $svc->id, 'name' => 'Brake service', 'price' => 1200, 'mechanic_id' => $mech->id])->assertHasNoActionErrors();
        $v->callAction('addPart', ['item' => (string) $oil->id, 'qty' => 2])->assertHasNoActionErrors();
        $this->assertEquals([5, 1200], [$oil->fresh()->stock, $j->fresh()->service_charge]); // এস্টিমেটে স্টক কমে না

        // অনুমতি ছাড়া কাজ বা পার্টস নয়
        $w = GarageWork::sole();
        $v->call('setWork', $w->id, 'doing')->call('takeParts');
        $this->assertSame(['todo', 5.0], [$w->fresh()->status, (float) $oil->fresh()->stock]);

        $v->callAction('estimate', ['how' => 'link', 'sms' => true])->assertHasNoActionErrors();
        $this->assertSame('approval', $j->fresh()->status);
        Queue::assertPushed(SendRepairSms::class, fn ($x) => str_contains($x->message, 'Tk 2,400') && str_contains($x->message, '/job/'.$j->token));
        $a = $j->approvals()->sole();
        $this->get('/job/'.$j->token)->assertOk()->assertSee('Please check this estimate')->assertSee('2,400.00')->assertSee('Approve')->assertDontSee('01811000333');
        $this->post('/job/'.$j->token, ['approval' => $a->id, 'answer' => 'approve'])->assertRedirect('/job/'.$j->token);
        $this->get('/job/'.$j->token)->assertOk()->assertDontSee('Please check this estimate');
        $this->assertSame(['approved', 'repairing'], [$a->fresh()->status, $j->fresh()->status]);

        // মিস্ত্রি: নিজের কাজ, দাম দেখে না, কার্ডের পেজ খুলতে পারে না
        $this->actingAs($mech, 'web');
        Livewire::test(MyWork::class)->assertOk()->assertSee('Brake service')->assertDontSee('1,200')->call('set', $w->id, 'doing')->call('set', $w->id, 'done');
        $this->get('/admin/garage/cards')->assertForbidden();
        $this->get(route('admin.garage.print', [$j->id, 'bill']))->assertForbidden();
        $this->actingAs($this->mgr, 'web');
        $this->assertSame('done', $w->fresh()->status);

        // পার্টস না নিলে Ready নয়
        $v = Livewire::test(ViewGarageJob::class, ['record' => $j->id]);
        $this->fails(fn () => $this->g->finalCheck($j, $this->g->checklist(), false, $this->mgr), 'not taken from stock');
        $v->call('takeParts');
        $this->assertEquals(3, $oil->fresh()->stock);
        $this->fails(fn () => $this->g->finalCheck($j, ['Brakes tested'], false, $this->mgr), 'Final check is not complete');
        $this->fails(fn () => $this->g->bill($j, [], $this->mgr), 'final check first');
        $v->callAction('final', ['done' => $this->g->checklist(), 'sms' => true])->assertHasNoActionErrors();
        Queue::assertPushed(SendRepairSms::class, fn ($x) => str_contains($x->message, 'is ready'));

        $v->callAction('bill', ['discount' => 100, 'paid' => 2300, 'method' => 'cash', 'next_service_on' => today()->addDays(90)->toDateString(), 'next_service_km' => 48000])->assertHasNoActionErrors();
        $o = Order::sole();
        $c = $j->card()->first();
        $this->assertEquals([2300, 0, 'paid'], [$o->total, $o->posDue(), $o->payment_status]);
        $this->assertSame('GP-000001', $c->gate_pass_no);
        $this->assertSame(today()->addDays(90)->toDateString(), Vehicle::sole()->service_due_on->toDateString());
        $this->assertEquals([2300, -1200, -1200, 800, 0], [$this->balance('cash'), $this->balance('repair_income'), $this->balance('sales'), $this->balance('cogs'), $this->balance('customer_receivable')]);

        foreach (['card' => 'JOB CARD', 'workshop' => 'WORKSHOP COPY', 'bill' => 'LABOUR', 'gate' => 'GATE PASS'] as $t => $see) {
            $this->get(route('admin.garage.print', [$j->id, $t]))->assertOk()->assertSee($see);
        }
        $this->get(route('admin.garage.print', [$j->id, 'workshop']))->assertDontSee('1,200')->assertDontSee('01811000333')->assertDontSee('৳');
        $this->get('/admin/garage/cards/'.$j->id)->assertOk()->assertSee('GP-000001');
        $this->get('/job/'.$j->token)->assertOk()->assertSee('Delivered');
    }

    public function test_more_work_or_a_higher_price_needs_a_new_approval(): void
    {
        $j = $this->approved(1000);
        $this->assertSame('approved', $this->g->approvalState($j));
        $w = $j->works()->first();
        $this->g->saveWork($j, $w, ['name' => 'Brake service', 'price' => 800], $this->mgr); // কমলে লাগে না
        $this->assertSame('approved', $this->g->approvalState($j));
        $this->g->saveWork($j, $w, ['name' => 'Brake service', 'price' => 1100], $this->mgr);
        $this->assertSame('needed', $this->g->approvalState($j));
        $this->fails(fn () => $this->g->setWork($w->fresh(), 'doing', $this->mgr), 'has not approved');

        $a = $this->g->sendEstimate($j, false, $this->mgr);
        $this->g->saveWork($j, null, ['name' => 'Extra', 'price' => 500], $this->mgr);
        $this->post('/job/'.$j->token, ['approval' => $a->id, 'answer' => 'approve'])->assertSessionHas('msg', 'The estimate has changed. Please read the new one.'); // পুরনো তালিকায় রাজি হওয়া চলে না
        $b = $this->g->sendEstimate($j, false, $this->mgr);
        $this->assertSame('replaced', $a->fresh()->status);
        $this->post('/job/'.$j->token, ['approval' => $b->id, 'answer' => 'reject', 'note' => 'Too costly'])->assertRedirect();
        $this->assertSame(['rejected', 'rejected'], [$b->fresh()->status, $this->g->approvalState($j->fresh())]);
        $this->fails(fn () => $this->g->setWork($w->fresh(), 'doing', $this->mgr), 'rejected');

        app(SettingsRepository::class)->set(Garage::NEED_APPROVAL, '0');
        $this->g->setWork($w->fresh(), 'doing', $this->mgr);
        $this->assertSame('doing', $w->fresh()->status);
    }

    public function test_gate_pass_on_due_needs_the_permission(): void
    {
        $j = $this->ready($this->approved());
        $seller = $this->staff(User::ROLE_ORDER_STAFF);
        $this->g->bill($j, ['paid' => 400, 'method' => 'cash', 'release' => true], $seller); // অনুমতি নেই, তাই release কাজ করে না
        $j->refresh();
        $this->assertNull($j->card->gate_pass_no);
        $this->assertEquals(600, $this->g->due($j));
        $this->fails(fn () => $this->g->gatePass($j, null, $seller), 'is due');
        $this->g->gatePass($j, 'Known customer', $this->mgr);
        $this->assertSame('GP-000001', $j->card->fresh()->gate_pass_no);
        $this->fails(fn () => $this->g->gatePass($j, null, $this->mgr), 'already given');
    }

    public function test_second_card_comeback_and_vehicle_history(): void
    {
        $j = $this->approved();
        $this->assertCount(1, Garage::openCards(Vehicle::sole()));
        $this->ready($j);
        $this->g->bill($j, ['paid' => 1000, 'method' => 'cash'], $this->mgr);
        $k = $this->open(['plate' => 'DHAKA METRO GA-123456', 'comeback_of' => $j->id]);
        $this->assertSame(1, Vehicle::count()); // একই গাড়ি, আলাদা লেখা
        $this->assertSame($j->id, $k->card->comeback_of);
        $this->fails(fn () => $this->open(['plate' => 'CTG 11-1111', 'comeback_of' => $j->id]), 'another vehicle');
        $this->assertSame(1, Vehicle::count());
        Livewire::test(ViewVehicle::class, ['record' => Vehicle::sole()->id])->assertOk()->assertSee($j->job_no)->assertSee($k->job_no);
        Livewire::test(ListVehicles::class)->assertOk()->assertSee('GA 12-3456');
        Livewire::test(CreateVehicle::class)->fillForm(['plate' => 'Dhaka Metro Ga 123456', 'kind' => 'car'])->call('create')->assertHasFormErrors(['plate']);
        Livewire::test(EditVehicle::class, ['record' => Vehicle::sole()->id])->fillForm(['color' => 'White'])->call('save')->assertHasNoFormErrors();
        // Repair-এর তালিকায় গাড়ির কার্ড নেই, আর তার পাতা গ্যারেজে পাঠায়
        Livewire::test(ListRepairJobs::class)->assertOk()->assertDontSee($k->job_no);
        $this->get('/admin/repair-jobs/'.$k->id)->assertRedirect('/admin/garage/cards/'.$k->id);
        Livewire::test(ListGarageJobs::class)->assertOk()->assertSee($k->job_no);
    }

    public function test_cancel_puts_parts_back(): void
    {
        $p = $this->part();
        $j = $this->open(['advance' => 300, 'advance_method' => 'cash']);
        $this->g->planPart($j, $p->id, null, 2, null, $this->mgr);
        $this->g->recordApproval($j, 'counter', 'Rahim', null, $this->mgr);
        $this->assertSame(1, $this->g->issue($j, null, $this->mgr));
        $this->g->putBack($j, $j->garageParts()->first()->id, $this->mgr);
        $this->assertEquals(5, $p->fresh()->stock);
        $this->g->issue($j, null, $this->mgr);
        $this->g->cancel($j, 'Sold the car', 'cash', $this->mgr);
        $this->assertEquals([5, 'cancelled', 0], [$p->fresh()->stock, $j->fresh()->status, $this->balance('cash')]);
    }

    public function test_outside_work_goes_to_the_supplier_and_into_profit(): void
    {
        $s = Supplier::create(['name' => 'Lathe Shop', 'phone' => '01711000999', 'is_active' => true]);
        $j = $this->approved(1500);
        $w = $j->works()->first();
        $this->g->sendOutside($j, $w, $s->id, 900, 'L-7', $this->mgr);
        $this->fails(fn () => $this->g->sendOutside($j, $w, $s->id, 900, null, $this->mgr), 'already booked');
        $this->fails(fn () => $this->g->removeWork($j, $w->id, $this->mgr), 'supplier bill');
        $p = Purchase::sole();
        $this->assertEquals([900, 'received', -900, 900], [$p->total, $p->status, $this->balance('supplier_payable'), $this->balance('inventory')]);
        $this->get('/admin/purchases')->assertOk()->assertSee($p->purchase_no);
        $this->get(route('admin.print', ['type' => 'purchase', 'id' => $p->id]))->assertOk()->assertSee('Outside work');
        $this->ready($j);
        $this->g->bill($j, ['paid' => 1500, 'method' => 'cash'], $this->mgr);
        $this->assertEquals([0, 900, -900], [$this->balance('inventory'), $this->balance('cogs'), $this->balance('supplier_payable')]);
        foreach (['vehicle', 'mechanic', 'work'] as $by) {
            Livewire::test(GarageReport::class)->set('by', $by)->assertOk()->assertSee('600'); // ১৫০০ − ৯০০
        }

        // বাতিল কার্ড: সাপ্লায়ারের দেনা থাকে, খরচ ক্ষতিতে
        $k = $this->approved(500, ['plate' => 'CTG 11-2222']);
        $this->g->sendOutside($k, $k->works()->first(), $s->id, 300, null, $this->mgr);
        $this->g->cancel($k, null, 'cash', $this->mgr);
        $this->assertEquals([0, 300, -1200], [$this->balance('inventory'), $this->balance('damage_loss'), $this->balance('supplier_payable')]);
    }

    public function test_mechanic_commission(): void
    {
        app(SettingsRepository::class)->set(Garage::COMMISSION, '10');
        GarageService::create(['name' => 'Denting', 'price' => 2000, 'commission_percent' => 20, 'is_active' => true]);
        $m = $this->staff(User::ROLE_MECHANIC);
        $j = $this->approved(1000, [], $m);
        $this->g->saveWork($j, null, ['garage_service_id' => GarageService::sole()->id, 'mechanic_id' => $m->id], $this->mgr);
        $this->g->recordApproval($j, 'phone', 'Rahim', null, $this->mgr);
        $this->ready($j);
        $this->assertSame(['works' => 2, 'labour' => 3000.0, 'amount' => 500.0], Garage::commissions([$m->id], now()->format('Y-m'))[$m->id]);
        $this->assertSame([], Garage::commissions([$m->id], now()->subMonth()->format('Y-m')));
    }

    public function test_service_reminder_once_and_only_when_switched_on(): void
    {
        $j = $this->ready($this->approved());
        $this->g->bill($j, ['paid' => 1000, 'method' => 'cash', 'next_service_on' => today()->addDays(5)->toDateString()], $this->mgr);
        $this->artisan('garage:remind')->assertSuccessful();
        Queue::assertNotPushed(SendGarageSms::class); // ডিফল্ট বন্ধ
        app(SettingsRepository::class)->set(Garage::REMIND, '1');
        Vehicle::sole()->update(['insurance_until' => today()->subDays(3), 'fitness_until' => today()->subDays(90)]);
        $this->assertSame(2, app(Reminders::class)->runAuto()); // সার্ভিস + ইন্স্যুরেন্স; ৯০ দিন আগেরটা নয়
        $this->assertSame(0, app(Reminders::class)->runAuto());
        Queue::assertPushed(SendGarageSms::class, 2);
        $this->assertSame(2, VehicleReminder::count());
    }

    public function test_kilometres_predict_the_next_service(): void
    {
        $j = $this->open(['km_in' => 10000]);
        $j->card->update(['checked_in_at' => now()->subDays(100)]);
        app(\App\Services\Repair\Repairs::class)->cancel($j, null, 'cash', $this->mgr);
        Vehicle::sole()->update(['next_service_km' => 15500]);
        $this->open(['km_in' => 15000]);
        $v = Vehicle::sole();
        $this->assertEquals(50, $v->km_per_day);
        $this->assertSame(today()->addDays(10)->toDateString(), $v->service_due_on->toDateString());
    }

    public function test_parts_that_fit_come_first_and_packages(): void
    {
        $fit = $this->part(3, 'Axio brake pad');
        $this->part(3, 'Bike chain');
        $fit->fitments()->create(['brand' => 'Toyota', 'model' => 'Axio', 'year_from' => 2012, 'year_to' => 2018]);
        $j = $this->open();
        $o = Fitment::options($j->card->vehicle, '', $j->warehouse_id);
        $this->assertCount(1, $o);
        $this->assertStringContainsString('✓ Fits', reset($o));
        $this->assertStringContainsString('stock 3', reset($o));
        $j->card->vehicle->update(['year' => 2020]);
        $this->assertTrue(Fitment::productIds($j->card->vehicle->fresh())->isEmpty());

        $undo = \Filament\Forms\Components\Repeater::fake();
        Livewire::test(ManageGaragePackages::class)->callAction('create', ['name' => '5,000 km service', 'is_active' => true,
            'works' => [['name' => 'Oil change', 'price' => 300]], 'parts' => [['item' => (string) $fit->id, 'qty' => 2, 'unit_price' => 550]]])->assertHasNoActionErrors();
        $undo();
        $this->g->applyPackage($j, GaragePackage::sole(), null, $this->mgr);
        $this->assertEquals(1400, Garage::sum($this->g->lines($j)));
        Livewire::test(ManageGarageServices::class)->callAction('create', ['name' => 'Wash', 'price' => 200, 'is_active' => true])->assertHasNoActionErrors();
        $this->assertSame('Wash', GarageService::sole()->name);
    }

    public function test_photos_are_private_and_pages_follow_the_module(): void
    {
        Storage::fake('local');
        $j = $this->approved();
        Storage::disk('local')->put('garage/1/a.webp', 'x');
        $ph = GaragePhoto::create(['repair_job_id' => $j->id, 'path' => 'garage/1/a.webp', 'created_by' => $this->mgr->id]);
        $this->get(route('admin.garage.photo', $ph->id))->assertOk();
        // ব্রাউজার থেকে বানানো path দিয়ে অন্য private ফাইল নেয়া যায় না; আসল ছবি যায়
        Storage::disk('local')->put('backups/db.sql.gz', 'secret');
        Livewire::test(ViewGarageJob::class, ['record' => $j->id])->mountAction('addPhoto')
            ->set('mountedActionsData.0.files', ['a' => 'backups/db.sql.gz', 'b' => 'garage/'.$j->id.'/../../backups/db.sql.gz'])
            ->tap(fn ($v) => $this->assertSame(['a' => null, 'b' => null], $v->instance()->getFormUploadedFiles('mountedActionsData.0.files'))) // প্রিভিউয়ের লিংকও নয়
            ->callMountedAction();
        $this->assertSame(0, GaragePhoto::where('path', 'like', '%backups%')->count());
        Livewire::test(ViewGarageJob::class, ['record' => $j->id])->callAction('addPhoto', ['files' => [\Illuminate\Http\UploadedFile::fake()->image('dent.jpg', 200, 200)]])->assertHasNoActionErrors();
        $this->assertSame(2, GaragePhoto::count());
        Storage::disk('local')->assertExists(GaragePhoto::latest('id')->value('path'));
        Livewire::test(WorkBoard::class)->assertOk()->assertSee('GA 12-3456');
        Livewire::test(GarageSettings::class)->assertOk()->call('save')->assertHasNoErrors();
        $this->get(route('admin.garage.print', [$j->id, 'estimate']))->assertOk()->assertSee('Brake service');

        $this->actingAs($this->staff(User::ROLE_MECHANIC), 'web');
        $this->get(route('admin.garage.photo', $ph->id))->assertForbidden();
        $this->actingAs($this->mgr, 'web');
        Modules::save(['garage' => false]);
        $this->get(route('admin.garage.photo', $ph->id))->assertForbidden();
        $this->get('/admin/garage/cards')->assertForbidden();
        $this->get('/admin/garage/my-work')->assertForbidden();
        $this->get('/admin/repair-jobs/'.$j->id)->assertOk(); // গ্যারেজ বন্ধ থাকলে সাধারণ মেরামতের পাতা
        $this->assertSame(1, GarageCard::count());
    }
}
