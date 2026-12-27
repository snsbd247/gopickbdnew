<?php

namespace Tests\Feature;

use App\Filament\Pages\Pharmacy\ExpiryReturn;
use App\Filament\Pages\Pharmacy\ImportMedicines;
use App\Filament\Pages\Pharmacy\PharmacyReport;
use App\Filament\Pages\Pharmacy\PharmacySettings;
use App\Filament\Pages\Pos\PointOfSale;
use App\Filament\Resources\CompanyReturnResource\Pages\ListCompanyReturns;
use App\Filament\Resources\CompanyReturnResource\Pages\ViewCompanyReturn;
use App\Filament\Resources\PrescriptionResource\Pages\ListPrescriptions;
use App\Filament\Resources\ProductResource\Pages\EditProduct;
use App\Filament\Resources\PurchaseResource\Pages\CreatePurchase;
use App\Filament\Resources\RefillResource\Pages\ManageRefills;
use App\Filament\Resources\SaleResource\Pages\CreateSale;
use App\Jobs\SendShopSms;
use App\Models\Account;
use App\Models\CompanyReturn;
use App\Models\Customer;
use App\Models\JournalLine;
use App\Models\Medicine;
use App\Models\Order;
use App\Models\PosTerminal;
use App\Models\Prescription;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Purchase;
use App\Models\Refill;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Inventory\PurchaseService;
use App\Services\Inventory\StockService;
use App\Services\Order\CheckoutException;
use App\Services\Pharmacy\CompanyReturns;
use App\Services\Pharmacy\MedicineImport;
use App\Services\Pharmacy\Pharmacy;
use App\Services\Pharmacy\Refills;
use App\Services\Pos\PosService;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/** ফার্মেসি (মডিউল pharmacy, plan.md §১৪.ঠ ৭, ৮) */
class PharmacyTest extends TestCase
{
    use RefreshDatabase;

    private User $mgr;

    private int $wh;

    private Supplier $sup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Modules::save(['pharmacy' => true, 'pos' => true, 'inventory' => true, 'purchases' => true, 'purchase_orders' => true, 'accounting' => true, 'returns' => true, 'due_book' => true, 'store_sales' => true, 'locations' => true]);
        $this->mgr = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $this->mgr->assignRole(User::ROLE_MANAGER);
        $this->actingAs($this->mgr, 'web');
        $this->wh = app(StockService::class)->defaultWarehouse()->id;
        $this->sup = Supplier::create(['name' => 'Beximco depot', 'phone' => '01711000222']);
    }

    private function med(string $name, array $m = [], array $p = []): Product
    {
        $x = Product::factory()->create($p + ['name' => $name, 'price' => 1.2, 'sale_price' => null, 'cost_price' => 1, 'stock' => 0]);
        Medicine::create($m + ['product_id' => $x->id, 'generic' => 'Paracetamol', 'strength' => '500 mg', 'form' => 'Tablet', 'company' => 'Beximco', 'strip_size' => 10, 'box_strips' => 10]);

        return $x->fresh();
    }

    /** কেনা: $pack = বক্স/পাতা ধরে লেখা */
    private function buy(Product $p, string $batch, string $expiry, array $pack, float $discount = 0): Purchase
    {
        $po = Purchase::create(['purchase_no' => 'P-'.$batch, 'supplier_id' => $this->sup->id, 'warehouse_id' => $this->wh, 'purchase_date' => now()->toDateString(), 'subtotal' => 0, 'total' => 0, 'paid' => 0, 'discount' => $discount, 'status' => 'draft']);
        $po->items()->create(['product_id' => $p->id, 'description' => $p->name, 'qty' => 1, 'unit_cost' => 0, 'line_total' => 0, 'batch_no' => $batch, 'expiry_date' => $expiry, 'pack' => $pack]);
        app(PurchaseService::class)->recalc($po->fresh());
        app(PurchaseService::class)->receive($po->fresh());

        return $po->fresh('items');
    }

    private function shift(): \App\Models\PosSession
    {
        return app(PosService::class)->openSession(PosTerminal::firstOrCreate(['name' => 'Counter 1'], ['warehouse_id' => $this->wh]), $this->mgr, 0);
    }

    private function bal(string $key): float
    {
        return round((float) JournalLine::where('account_id', Account::where('system_key', $key)->value('id'))->sum(\DB::raw('debit - credit')), 2);
    }

    public function test_buying_by_box_with_bonus_and_discount(): void
    {
        $p = $this->med('Napa');
        $this->assertTrue((bool) $p->track_batches);
        // ১০ বক্স কেনা, ১ বক্স বোনাস, বক্স ১০০ টাকা, ১০% ছাড়, MRP ১২০
        $po = $this->buy($p, 'B1', now()->addYear()->toDateString(), ['unit' => 'box', 'qty' => 10, 'bonus' => 1, 'price' => 100, 'discount' => 10, 'mrp' => 120], 90);
        $i = $po->items[0];
        $this->assertEquals([1100, 900, 1.2], [$i->qty, $i->line_total, $i->mrp]);
        $this->assertEquals(810, $po->total); // পুরো বিলে আরো ৯০ ছাড়
        $b = ProductBatch::where('batch_no', 'B1')->first();
        $this->assertEquals([1100, 1.2], [$b->qty_left, $b->mrp]);
        $this->assertEquals(0.74, (float) $p->fresh()->cost_price); // ৮১০ / ১১০০
        $this->assertEquals(1.2, (float) $p->fresh()->price);

        foreach ([['', now()->addYear()->toDateString(), 'batch number'], ['B2', now()->subDay()->toDateString(), 'expired']] as [$batch, $exp, $msg]) {
            try {
                $this->buy($p, $batch, $exp, ['unit' => 'strip', 'qty' => 1, 'price' => 10, 'mrp' => 12]);
                $this->fail('Received without a good batch.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString($msg, $e->getMessage());
            }
        }
        $this->expectExceptionMessage('more than the MRP');
        $this->buy($p, 'B3', now()->addYear()->toDateString(), ['unit' => 'strip', 'qty' => 1, 'price' => 100, 'mrp' => 12]);
    }

    public function test_price_comes_from_the_batch_and_never_over_mrp(): void
    {
        $p = $this->med('Napa');
        $this->buy($p, 'OLD', now()->addMonths(3)->toDateString(), ['unit' => 'strip', 'qty' => 1, 'price' => 8, 'mrp' => 10]);
        $this->buy($p, 'NEW', now()->addYear()->toDateString(), ['unit' => 'strip', 'qty' => 10, 'price' => 12, 'mrp' => 15]);
        $s = $this->shift();
        $sell = fn (float $qty) => app(PosService::class)->checkout($s, ['items' => [['product_id' => $p->id, 'qty' => $qty]], 'payments' => [['method' => 'cash', 'amount' => 1000, 'tendered' => 1000]]], $this->mgr);
        $q = app(PosService::class)->quote($s, [['product_id' => $p->id, 'qty' => 15]]);
        $this->assertEquals(17.5, $q['total']); // ১০ × ১ + ৫ × ১.৫
        $o = app(PosService::class)->checkout($s, ['items' => [['product_id' => $p->id, 'qty' => 15]], 'payments' => [['method' => 'cash', 'amount' => $q['total']]]], $this->mgr);
        $this->assertEquals(17.5, $o->total);
        $this->assertEquals([0, 95], [ProductBatch::where('batch_no', 'OLD')->value('qty_left'), ProductBatch::where('batch_no', 'NEW')->value('qty_left')]);

        app(SettingsRepository::class)->set(Pharmacy::LICENCE, 'DHA-1234');
        $this->get(route('admin.pos.receipt', $o))->assertOk()->assertSee('Batch OLD')->assertSee('Batch NEW')->assertSee('DHA-1234');
        // পণ্যের দাম ভুলে বেশি লেখা থাকলেও ব্যাচের MRP
        $p->update(['price' => 99]);
        $this->assertEquals(1.5, app(PosService::class)->quote($s, [['product_id' => $p->id, 'qty' => 1]])['total']);
        // সেল প্রাইস থাকলে MRP থেকে কম
        $p->update(['price' => 1.5, 'sale_price' => 1.35]);
        $this->assertEquals(13.5, app(PosService::class)->quote($s, [['product_id' => $p->id, 'qty' => 10]])['total']);
        // মডিউল বন্ধ: আগের মতো পণ্যের দামে
        Modules::save(['pharmacy' => false, 'pos' => true, 'inventory' => true]);
        $this->assertEquals(1.35, round(app(PosService::class)->quote($s, [['product_id' => $p->id, 'qty' => 1]])['total'], 2));
    }

    public function test_pos_screen_strips_alternatives_and_prescription(): void
    {
        Storage::fake('local');
        $napa = $this->med('Napa', ['rx' => true]);
        $ace = $this->med('Ace', ['company' => 'Square']);
        $this->med('Ace Syrup', ['strength' => '120 mg/5 ml', 'form' => 'Syrup', 'strip_size' => 1, 'box_strips' => 1]);
        $this->buy($napa, 'N1', now()->addYear()->toDateString(), ['unit' => 'strip', 'qty' => 2, 'price' => 8, 'mrp' => 10]);
        $this->buy($ace, 'A1', now()->addMonth()->toDateString(), ['unit' => 'box', 'qty' => 1, 'price' => 80, 'mrp' => 110]);
        $this->shift();
        $t = Livewire::test(PointOfSale::class)->set('search', 'paracet')->assertSee('Napa')->assertSee('Paracetamol 500 mg')->assertSee('Beximco')->assertSee('/strip', false)
            ->call('add', $napa->id)->assertSet('cart.'.$napa->id.'-0.qty', 10)->assertSee('1 strip')
            ->call('addPack', $napa->id.'-0', 'strip')->assertSet('cart.'.$napa->id.'-0.qty', 20);
        // স্টকের বেশি → অন্য কোম্পানির একই ওষুধ সামনে আসে
        $t->call('addPack', $napa->id.'-0', 'box')->set('altFor', $napa->id)->assertSee('Same medicine, other companies')->assertSee('Square');
        $this->assertSame([$ace->id], $t->instance()->alternatives()->pluck('id')->all());
        $t->call('takeAlternative', $ace->id)->assertSet('altFor', null);
        $this->assertArrayHasKey($ace->id.'-0', $t->get('cart'));
        $t->call('add', $napa->id)->call('startPay')->assertSet('paying', true)->assertSee('Prescription')->call('complete')->assertSet('paying', true);
        $this->assertSame(0, Order::count());
        $t->set('rx.doctor', 'Dr. Rahim')->set('rx.patient', 'Karim')->set('rx.age', '45')->set('rxPhoto', UploadedFile::fake()->image('p.jpg'))->call('complete')->assertSet('paying', false)->assertSet('rx', []);
        $rx = Prescription::first();
        $this->assertSame(['Dr. Rahim', 'Karim', '45'], [$rx->doctor, $rx->patient, $rx->patient_age]);
        Storage::disk('local')->assertExists($rx->photo);
        $this->get(route('admin.pharmacy.photo', $rx->id))->assertOk();
        $this->get(route('admin.pharmacy.register'))->assertOk()->assertSee('Karim')->assertSee('Napa × ');
        Livewire::test(ListPrescriptions::class)->assertSee('Dr. Rahim')->set('f.month', now()->format('Y-m'))->assertSee('Karim')->set('card', 'photo')->assertSee('Karim');

        // অন্য স্টাফ (শুধু অর্ডার) ছবি দেখতে পারে না
        $staff = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $staff->assignRole(User::ROLE_ORDER_STAFF);
        $this->actingAs($staff, 'web')->get(route('admin.pharmacy.photo', $rx->id))->assertForbidden();
    }

    public function test_prescription_rule_can_be_turned_off_and_sale_form_keeps_it(): void
    {
        $p = $this->med('Sedil', ['generic' => 'Diazepam', 'strength' => '5 mg', 'rx' => true]);
        $this->buy($p, 'S1', now()->addYear()->toDateString(), ['unit' => 'strip', 'qty' => 5, 'price' => 8, 'mrp' => 10]);
        $data = ['warehouse_id' => $this->wh, 'name' => 'Karim', 'phone' => '01811000333', 'items' => [['product_id' => $p->id, 'qty' => 10]], 'payments' => [['method' => 'cash', 'amount' => 10]]];
        try {
            app(\App\Services\Sales\StoreSales::class)->create($data, $this->mgr);
            $this->fail('Sold without prescription.');
        } catch (CheckoutException $e) {
            $this->assertStringContainsString('Sedil', $e->getMessage());
        }
        app(\App\Services\Sales\StoreSales::class)->create($data + ['rx' => ['doctor' => 'Dr. A', 'patient' => 'Karim']], $this->mgr);
        $this->assertSame(1, Prescription::count());
        app(SettingsRepository::class)->set(Pharmacy::NEED_RX, '0');
        app(\App\Services\Sales\StoreSales::class)->create($data, $this->mgr);
        $this->assertSame(1, Prescription::count());
        Livewire::test(CreateSale::class)->assertOk();
    }

    public function test_medicine_list_is_imported_with_batches_once(): void
    {
        $i = app(MedicineImport::class);
        $this->assertSame(['2027-12-31', '2027-12-31', '2027-12-31', '2028-02-29', '2027-12-05', null, null], array_map([MedicineImport::class, 'date'], ['2027-12-31', '12/2027', 'Dec-27', 'Feb 2028', '05/12/2027', '31/02/2027', 'soon']));
        $sheet = [['Name', 'Generic Name', 'Strength', 'Type', 'Company', 'Pcs per strip', 'Strips per box', 'MRP', 'TP', 'Rx', 'Batch No', 'Exp', 'Qty'],
            ['Napa', 'Paracetamol', '500 mg', 'Tab', 'Beximco', '10', '50', '12', '10', '', 'B1', '12/2030', '5'],
            ['Seclo 20', 'Omeprazole', '20 mg', 'Cap', 'Square', '10', '10', '60', '52', 'yes', '', '', ''],
            ['', 'X'], ['Bad', 'Y', '', '', '', '', '', '10', '12'], ['NoBatch', 'Z', '', '', '', '', '', '10', '8', '', '', '', '4'], ['Date', 'Z', '', '', '', '', '', '10', '8', '', 'B', 'soon', '4']];
        $r = $i->read($sheet, ['price_unit' => 'strip', 'stock_unit' => 'strip']);
        $this->assertSame([2, 3], array_keys($r['rows']));
        $this->assertSame([4, 5, 6, 7], array_keys($r['errors']));
        $n = $i->save($r['rows'], $this->wh, MedicineImport::category());
        $this->assertSame(['created' => 2, 'updated' => 0, 'batches' => 1, 'skipped' => 0], $n);
        $p = Product::where('name->en', 'Napa 500 mg')->first();
        $this->assertEquals([50, 1.2, 1.0], [$p->stock, (float) $p->price, (float) $p->cost_price]);
        $this->assertSame(['Tablet', 10, 50, false], [$p->medicine->form, $p->medicine->strip_size, $p->medicine->box_strips, $p->medicine->rx]);
        $this->assertTrue(Product::where('name->en', 'like', 'Seclo 20%')->first()->medicine->rx);
        $this->assertSame(['created' => 0, 'updated' => 2, 'batches' => 0, 'skipped' => 1], $i->save($r['rows'], $this->wh, MedicineImport::category()));
        $this->assertEquals(50, $p->fresh()->stock);

        $csv = UploadedFile::fake()->createWithContent('m.csv', "Name,Generic,MRP,Strip size\nAce,Paracetamol,10,10\n,None,1,1\n");
        Livewire::test(ImportMedicines::class)->set('file', $csv)->call('check')->assertSee('1 rows are ready')->assertSee('Row 3')->call('import')->assertSet('report', null);
        $this->assertEquals(1.0, (float) Product::where('name->en', 'Ace')->value('price'));
        try {
            $i->read([['Foo', 'Bar'], ['a', 'b']]);
            $this->fail('No header accepted.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('first row', $e->getMessage());
        }
    }

    public function test_near_expiry_goes_back_to_the_company_and_is_settled(): void
    {
        $p = $this->med('Napa');
        $this->buy($p, 'NEAR', now()->addDays(40)->toDateString(), ['unit' => 'strip', 'qty' => 10, 'price' => 10, 'mrp' => 12]); // ১০০ পিস, ১ টাকা করে
        $this->buy($p, 'FAR', now()->addYear()->toDateString(), ['unit' => 'strip', 'qty' => 10, 'price' => 10, 'mrp' => 12]);
        $near = ProductBatch::where('batch_no', 'NEAR')->first();
        $inv = $this->bal('inventory');
        $t = Livewire::test(ExpiryReturn::class)->assertSee('NEAR')->assertDontSee('FAR')->set('days', 10)->assertDontSee('NEAR')->set('days', 60)
            ->set('pick.'.$near->id.'.on', true)->call('make');
        $this->assertSame(0, CompanyReturn::count()); // কাকে পাঠাচ্ছেন বলা হয়নি
        $t->set('to', (string) $this->sup->id)->set('note', 'With the rep')->call('make')->assertRedirect();
        $r = CompanyReturn::first();
        $this->assertEquals([100, 0], [$r->value, $near->fresh()->qty_left]);
        $this->assertEquals(100, $p->fresh()->stock);
        $this->assertEquals([$inv - 100, 100], [$this->bal('inventory'), $this->bal('damage_loss')]);
        $this->get(route('admin.pharmacy.return', $r->id))->assertOk()->assertSee('NEAR')->assertSee('10 strips');
        Livewire::test(ListCompanyReturns::class)->assertSee($r->return_no);

        // বিল থেকে কাটা: বাকি কমে, লোকসানও কমে
        $due = (float) Purchase::sum('total');
        $owe = $this->bal('supplier_payable');
        Livewire::test(ViewCompanyReturn::class, ['record' => $r->id])->assertSee('NEAR')->callAction('settle', ['as' => 'bill', 'amount' => 80])->assertHasNoActionErrors();
        $this->assertSame(CompanyReturn::SETTLED, $r->fresh()->status);
        $this->assertEquals($due - 80, Purchase::all()->sum(fn ($x) => $x->due()));
        $this->assertEquals([$owe + 80, 20], [$this->bal('supplier_payable'), $this->bal('damage_loss')]);

        // টাকা হাতে
        $far = ProductBatch::where('batch_no', 'FAR')->first();
        $r2 = app(CompanyReturns::class)->create($this->sup->id, [$far->id => 50], null, $this->mgr);
        $cash = Account::where('system_key', 'cash')->first();
        $before = $this->bal('cash');
        app(CompanyReturns::class)->settle($r2, 'money', 40, $cash->id);
        $this->assertEquals([$before + 40, $owe + 80, 30], [$this->bal('cash'), $this->bal('supplier_payable'), $this->bal('damage_loss')]);
        try {
            app(CompanyReturns::class)->settle($r2, 'money', 40, $cash->id);
            $this->fail('Settled twice.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('already settled', $e->getMessage());
        }
        try {
            app(CompanyReturns::class)->create($this->sup->id, [$far->id => 500], null, $this->mgr);
            $this->fail('Returned more than the batch has.');
        } catch (RuntimeException) {
            $this->assertSame(2, CompanyReturn::count());
        }
        Livewire::test(PharmacyReport::class)->set('by', 'expiry')->assertSee('Beximco')->assertSee('150');
    }

    public function test_regular_patients_and_reminders(): void
    {
        Queue::fake();
        $p = $this->med('Insulin X', ['generic' => 'Insulin', 'strip_size' => 10]);
        $this->buy($p, 'I1', now()->addYear()->toDateString(), ['unit' => 'box', 'qty' => 5, 'price' => 80, 'mrp' => 100]);
        Livewire::test(ManageRefills::class)->callAction('create', ['phone' => '01811000444', 'name' => 'Rahima', 'product_id' => $p->id, 'per_day' => 2, 'runs_out_on' => today()->addDays(2)->toDateString(), 'remind' => true])->assertHasNoActionErrors()->assertSee('Rahima');
        $r = Refill::first();
        $refills = app(Refills::class);
        $this->assertSame(0, $refills->runAuto()); // সেটিং বন্ধ
        foreach ([Pharmacy::REFILL_SMS => '1', 'sms.enabled' => '1'] as $k => $v) {
            app(SettingsRepository::class)->set($k, $v);
        }
        $text = $refills->message($r->runs_out_on);
        $this->assertStringNotContainsStringIgnoringCase('insulin', $text);
        if (\App\Services\Due\DueBook::canSend()) {
            $this->assertSame(1, $refills->runAuto());
            $this->assertSame(0, $refills->runAuto()); // একই তারিখের জন্য একবারই
            Queue::assertPushed(SendShopSms::class, 1);
        }

        // POS থেকে এক মাসের: ৬০ পিস; বিক্রির পরে তারিখ ৩০ দিন এগোয়
        $s = $this->shift();
        $t = Livewire::withQueryParams(['regular' => '01811000444'])->test(PointOfSale::class)->assertSet('customerName', 'Rahima');
        $this->assertEquals(60, $t->get('cart')[$p->id.'-0']['qty']);
        app(PosService::class)->checkout($s, ['phone' => '01811000444', 'name' => 'Rahima', 'items' => [['product_id' => $p->id, 'qty' => 60]], 'payments' => [['method' => 'cash', 'amount' => 60]]], $this->mgr);
        $this->assertSame(today()->addDays(32)->toDateString(), $r->fresh()->runs_out_on->toDateString());
        Livewire::test(PointOfSale::class)->set('phone', '01811000444')->assertSee('Last bill again')->call('repeatLast')->assertSet('cart.'.$p->id.'-0.qty', fn ($q) => (float) $q === 60.0);
    }

    public function test_forms_reports_and_module_switch(): void
    {
        Repeater::fake();
        $p = $this->med('Napa');
        // কেনার ফর্ম: ওষুধ বাছলে বক্সের ঘর, মোট নিজে হিসাব
        Livewire::test(CreatePurchase::class)->fillForm(['supplier_id' => $this->sup->id, 'warehouse_id' => $this->wh, 'purchase_date' => now()->toDateString()])
            ->set('data.items.0.product_id', $p->id)->set('data.items.0.description', 'Napa')->set('data.items.0.pack', ['unit' => 'box', 'qty' => 2, 'bonus' => 0, 'price' => 90, 'discount' => 0, 'mrp' => 120])
            ->set('data.items.0.batch_no', 'F1')->set('data.items.0.expiry_date', now()->addYear()->toDateString())->call('create')->assertHasNoFormErrors();
        $po = Purchase::with('items')->latest('id')->first();
        $this->assertEquals([200, 180, 180], [$po->items[0]->qty, $po->items[0]->line_total, $po->total]);
        if ($po->status !== Purchase::RECEIVED) {
            app(PurchaseService::class)->receive($po);
        }
        $this->assertEquals(200, $p->fresh()->stock);

        $s = $this->shift();
        app(PosService::class)->checkout($s, ['items' => [['product_id' => $p->id, 'qty' => 100]], 'payments' => [['method' => 'cash', 'amount' => 120]]], $this->mgr);
        foreach (['generic' => 'Paracetamol', 'company' => 'Beximco', 'medicine' => 'Napa'] as $by => $see) {
            $this->assertEquals([120, 90, 30], array_values(array_slice(Livewire::test(PharmacyReport::class)->set('by', $by)->assertSee($see)->instance()->data()[0], 0, 3)));
        }
        Livewire::test(EditProduct::class, ['record' => $p->id])->assertSee('Generic')->fillForm(['medicine.strength' => '665 mg'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('665 mg', $p->medicine()->first()->strength);
        Livewire::test(PharmacySettings::class)->fillForm(['pharmacy__licence' => 'L-1', 'pharmacy__return_days' => 120])->call('save')->assertHasNoFormErrors();
        $this->assertSame(120, app(Pharmacy::class)->returnDays());
        $this->assertSame('L-1', app(Pharmacy::class)->licence());

        $urls = [ExpiryReturn::getUrl(), ImportMedicines::getUrl(), PharmacySettings::getUrl(), PharmacyReport::getUrl(), \App\Filament\Resources\RefillResource::getUrl(), \App\Filament\Resources\PrescriptionResource::getUrl(), \App\Filament\Resources\CompanyReturnResource::getUrl()];
        foreach ($urls as $u) {
            $this->get($u)->assertOk();
        }
        Modules::save(['pharmacy' => false, 'pos' => true, 'inventory' => true]);
        foreach ($urls as $u) {
            $this->get($u)->assertForbidden();
        }
        $this->get(route('admin.pharmacy.register'))->assertForbidden();
        Livewire::test(PointOfSale::class)->assertDontSee('/strip', false);
        Livewire::test(EditProduct::class, ['record' => $p->id])->assertDontSee('Pieces in a strip');
    }
}
