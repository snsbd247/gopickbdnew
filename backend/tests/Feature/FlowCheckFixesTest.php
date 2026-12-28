<?php

namespace Tests\Feature;

use App\Console\Commands\BackupRun;
use App\Filament\Pages\Account\MyProfile;
use App\Filament\Pages\AttendanceSheet;
use App\Filament\Resources\BranchResource;
use App\Filament\Resources\BrandResource\Pages\ListBrands;
use App\Filament\Resources\EmployeeResource\Pages\ListEmployees;
use App\Filament\Resources\EmployeeResource\Pages\ViewEmployee;
use App\Filament\Resources\PayrollRunResource\Pages\ViewPayrollRun;
use App\Livewire\NewOrderAlert;
use App\Models\Attendance;
use App\Models\Brand;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\DeliveryZone;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\JournalEntry;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Order;
use App\Models\Page;
use App\Models\Payment;
use App\Models\PosTerminal;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\ReturnRequest;
use App\Models\StockTransfer;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\ChartOfAccounts;
use App\Services\Accounting\Ledger;
use App\Services\Hrm\HrService;
use App\Services\Hrm\PayrollService;
use App\Services\Inventory\StockService;
use App\Services\Order\OrderService;
use App\Services\Order\OrderStatusService;
use App\Services\Pos\PosService;
use App\Services\Returns\ReturnService;
use App\Services\Settings\SettingsRepository;
use App\Support\Branches;
use App\Support\Modules;
use App\Support\Permissions;
use App\Sync\Applier;
use App\Sync\Capture;
use App\Sync\Changes;
use App\Sync\Node;
use App\Sync\Tables;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** v1.56.0: পুরো সফটওয়্যারের ফ্লো চেকে পাওয়া ভুলগুলো আবার না ফেরে */
class FlowCheckFixesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        app(ChartOfAccounts::class)->ensure();
        $this->admin = $this->staff(User::ROLE_SUPER_ADMIN);
        Changes::$lag = 0;
    }

    protected function tearDown(): void
    {
        Node::fake(null);
        Capture::flush();
        Tables::flush();
        parent::tearDown();
    }

    private function staff(string $role): User
    {
        $u = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $u->assignRole($role);

        return $u;
    }

    /** শুধু এই টিকগুলোর রোল */
    private function only(string ...$ticks): User
    {
        $name = 'T'.substr(md5(implode(',', $ticks)), 0, 8);
        Role::firstOrCreate(['name' => $name, 'guard_name' => 'web'])->givePermissionTo($ticks);

        return $this->staff($name);
    }

    private function bal(string $key): float
    {
        return app(Ledger::class)->balance(app(ChartOfAccounts::class)->get($key));
    }

    private function zone(): DeliveryZone
    {
        return DeliveryZone::firstOrCreate(['area_type' => 'inside_dhaka'], ['name' => ['en' => 'Dhaka'], 'charge' => 60, 'is_active' => true]);
    }

    private function body(Product $p, array $more = []): array
    {
        return $more + ['name' => 'Karim', 'phone' => '01711000111', 'address' => 'Mirpur 10, Dhaka', 'delivery_zone_id' => $this->zone()->id,
            'payment_method' => 'cod', 'items' => [['product_id' => $p->id, 'qty' => 1]]];
    }

    private function order(array $more = []): Order
    {
        return app(OrderService::class)->place($this->body(Product::factory()->create(['price' => 1000, 'stock' => 10, 'cost_price' => 600]), $more), Order::SOURCE_WEBSITE);
    }

    private function emp(array $over = []): Employee
    {
        return Employee::create($over + ['employee_code' => Employee::nextCode(), 'name' => 'Rahim', 'joining_date' => '2026-01-01', 'basic_salary' => 20000]);
    }

    // ---------------------------------------------------------------- হিসাব

    public function test_entry_numbers_go_past_9999_and_closed_year_keeps_its_profit(): void
    {
        $l = app(Ledger::class);
        [$cash, $sales] = [app(ChartOfAccounts::class)->get('cash'), app(ChartOfAccounts::class)->get('sales')];
        $e = $l->post('2026-12-01', [['account' => $cash, 'debit' => 500], ['account' => $sales, 'credit' => 500]], ['narration' => 'x']);
        $base = substr($e->entry_no, 0, -4);
        $e->forceFill(['entry_no' => $base.'9999'])->saveQuietly();
        $two = fn () => $l->post('2026-12-02', [['account' => $cash, 'debit' => 1], ['account' => $sales, 'credit' => 1]], ['narration' => 'y'])->entry_no;
        $this->assertSame([$base.'10000', $base.'10001'], [$two(), $two()]);
    }

    public function test_editing_an_old_expense_does_not_touch_this_month(): void
    {
        $cat = ExpenseCategory::firstOrCreate(['name' => 'Rent'], ['is_active' => true]);
        $e = Expense::create(['expense_category_id' => $cat->id, 'expense_date' => '2026-03-10', 'amount' => 700, 'method' => 'cash']);
        $e->update(['amount' => 900]);
        $this->assertSame(['2026-03'], JournalEntry::pluck('entry_date')->map(fn ($d) => $d->format('Y-m'))->unique()->values()->all());
        $this->assertSame(-900.0, $this->bal('cash'));
        $e->delete();
        $this->assertSame(['2026-03'], JournalEntry::pluck('entry_date')->map(fn ($d) => $d->format('Y-m'))->unique()->values()->all());
        $this->assertSame(0.0, $this->bal('cash'));
    }

    // ---------------------------------------------------------------- অর্ডার

    public function test_same_checkout_sent_twice_makes_one_order_and_long_ad_names_do_not_block(): void
    {
        $p = Product::factory()->create(['price' => 500, 'stock' => 10]);
        $body = $this->body($p, ['request_key' => 'abc123', 'utm_campaign' => str_repeat('Eid sale ', 40)]);
        $a = $this->postJson('/api/checkout', $body)->assertCreated()->json('order_no');
        $b = $this->postJson('/api/checkout', $body)->assertSuccessful()->json('order_no');
        $this->assertSame($a, $b);
        $this->assertSame(1, Order::count());
        $this->assertSame(9.0, (float) $p->fresh()->stock);
        $this->assertLessThanOrEqual(100, mb_strlen((string) Order::first()->utm_campaign));

        // একই key, অন্য ফোন: অন্যের অর্ডার দেখানো হয় না
        $this->assertNotSame($a, $this->postJson('/api/checkout', ['phone' => '01799999999'] + $body)->assertCreated()->json('order_no'));

        // আগেরটা বাতিল হয়ে গেলে (টাকা আসেনি) আবার চাপলে নতুন অর্ডার
        app(OrderStatusService::class)->change(Order::where('order_no', $a)->first(), Order::CANCELLED);
        $c = $this->postJson('/api/checkout', $body)->assertCreated()->json('order_no');
        $this->assertNotSame($a, $c);
        $this->assertSame(Order::PENDING, Order::where('order_no', $c)->value('status'));
    }

    /** তালিকার "Return to supplier" আর কিস্তির হিসাব: প্রতি সারিতে আলাদা query নয়, উত্তর আগের মতোই */
    public function test_purchase_list_knows_what_can_still_be_returned(): void
    {
        $p = Product::factory()->create(['stock' => 0]);
        $sup = Supplier::create(['name' => 'S1']);
        $svc = app(\App\Services\Inventory\PurchaseReturnService::class);
        foreach ([4, 0] as $back) {
            $pu = Purchase::create(['purchase_no' => Purchase::nextNumber(), 'supplier_id' => $sup->id, 'purchase_date' => now(), 'status' => 'received', 'subtotal' => 400, 'total' => 400, 'paid' => 0]);
            $i = $pu->items()->create(['product_id' => $p->id, 'description' => 'P', 'qty' => 4, 'unit_cost' => 100, 'line_total' => 400]);
            if ($back) {
                $r = \App\Models\PurchaseReturn::forceCreate(['return_no' => 'PR-T1', 'purchase_id' => $pu->id, 'supplier_id' => $sup->id, 'return_date' => now(), 'amount' => 400]);
                \App\Models\PurchaseReturnItem::forceCreate(['purchase_return_id' => $r->id, 'purchase_item_id' => $i->id, 'product_id' => $p->id, 'description' => 'P', 'qty' => $back, 'unit_cost' => 100, 'line_total' => 400]);
            }
            $row = \App\Services\Inventory\PurchaseReturnService::addReturnableQty(Purchase::query()->withCount('items'))->find($pu->id);
            $this->assertSame($back === 0, $svc->canReturn($row));
            $this->assertSame($back === 0, $svc->canReturn($pu->fresh()));
            $this->assertSame(1, (int) $row->items_count);
        }
    }

    public function test_browser_background_files_do_not_use_the_visitor_session(): void
    {
        Modules::save(['customer_app' => true]);
        foreach (['/manifest.webmanifest', '/sw.js'] as $u) { // নইলে ফর্মের একবারের বার্তা ("No job found") এদের খরচে হারায়
            $r = $this->get($u);
            $r->assertOk();
            $this->assertSame([], array_filter($r->headers->getCookies(), fn ($c) => str_contains($c->getName(), 'session')));
        }
        $this->get('/warranty')->assertOk();
        $this->get('/no-such-page')->assertNotFound();
    }

    public function test_affiliate_commission_keeps_the_rate_of_the_order_day(): void
    {
        Modules::save(['affiliate' => true]);
        $c = Customer::create(['name' => 'Aff', 'phone' => '01755555555']);
        $a = \App\Models\Affiliate::create(['customer_id' => $c->id, 'code' => 'AFF1', 'status' => 'approved', 'rate' => 10]);
        $o = $this->order();
        $r = app(\App\Services\Affiliate\Affiliates::class)->attach($o, 'AFF1');
        $this->assertSame(100.0, (float) $r->amount);
        $a->update(['rate' => 5]);
        $o->update(['discount' => 500]);
        app(\App\Services\Affiliate\Affiliates::class)->onStatus($o->fresh(), Order::DELIVERED);
        $this->assertSame([500.0, 50.0], [(float) $r->fresh()->base_amount, (float) $r->fresh()->amount]);
    }

    public function test_cancelled_order_gives_the_coupon_use_back(): void
    {
        Coupon::create(['code' => 'ONE', 'type' => 'fixed', 'value' => 50, 'usage_limit' => 1, 'is_active' => true]);
        $o = $this->order(['coupon' => 'ONE']);
        $this->assertSame(1, (int) Coupon::first()->used_count);
        app(OrderStatusService::class)->change($o, Order::CANCELLED);
        $this->assertSame(0, (int) Coupon::first()->used_count);
    }

    public function test_order_news_goes_only_to_staff_who_can_see_orders(): void
    {
        $o = $this->order();
        $keeper = $this->only('products.view');
        $seller = $this->staff(User::ROLE_ORDER_STAFF);
        DB::table('notifications')->delete();
        NewOrderAlert::notifyStaff($o);
        $this->assertSame(0, $keeper->notifications()->count());
        $this->assertSame(1, $seller->notifications()->count());
    }

    // ---------------------------------------------------------------- পেমেন্ট

    public function test_bkash_timeout_is_checked_again_and_credited_once(): void
    {
        $s = app(SettingsRepository::class);
        $s->set('payment.bkash.enabled', '1');
        $s->set('payment.bkash.mode', 'sandbox');
        foreach (['app_key', 'app_secret', 'username', 'password'] as $k) {
            $s->set('payment.bkash.'.$k, 'test-'.$k, encrypted: true);
        }
        $down = true;
        Http::fake(function ($r) use (&$down) {
            return match (true) {
                str_contains($r->url(), 'token/grant') => Http::response(['id_token' => 'T']),
                str_contains($r->url(), 'checkout/create') => Http::response(['paymentID' => 'PAY1', 'bkashURL' => 'https://sandbox.bka.sh/pay/PAY1', 'statusCode' => '0000']),
                $down => throw new ConnectionException('timeout'),
                default => Http::response(['transactionStatus' => 'Completed', 'amount' => '1060.00', 'trxID' => 'TRX1']),
            };
        });
        $no = $this->postJson('/api/checkout', $this->body(Product::factory()->create(['price' => 1000]), ['payment_method' => 'bkash']))->assertCreated()->json('order_no');
        $this->get('/payments/bkash/callback?paymentID=PAY1&status=success');
        $this->assertSame(Payment::INITIATED, Payment::first()->status); // FAILED নয়: টাকা কাটা হয়ে থাকতে পারে

        $down = false;
        Payment::query()->update(['created_at' => now()->subMinutes(20)]);
        $this->artisan('payments:recheck')->assertSuccessful();
        $this->artisan('payments:recheck')->assertSuccessful();
        $o = Order::where('order_no', $no)->first();
        $this->assertSame(['paid', 1060.0], [$o->payment_status, (float) $o->advance_paid]);

        // ফেরত দেয়া টাকা পুরনো লিংক খুললে আবার জমা হয় না
        Payment::query()->update(['status' => Payment::REFUNDED]);
        $this->get('/payments/bkash/callback?paymentID=PAY1&status=success');
        $this->assertSame(Payment::REFUNDED, Payment::first()->status);
    }

    // ---------------------------------------------------------------- রিটার্ন আর শিফট

    public function test_refund_is_capped_to_money_received_and_leaves_the_drawer(): void
    {
        Modules::save(['pos' => true, 'returns' => true]);
        $wh = app(StockService::class)->defaultWarehouse();
        $t = PosTerminal::create(['name' => 'C1', 'warehouse_id' => $wh->id]);
        $p = Product::factory()->create(['price' => 500, 'stock' => 10, 'cost_price' => 300]);
        $s = app(PosService::class)->openSession($t, $this->admin, 1000);
        $o = app(PosService::class)->checkout($s, ['phone' => '01811000222', 'name' => 'Karim', 'items' => [['product_id' => $p->id, 'qty' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 400]]], $this->admin);
        $this->assertSame(600.0, $this->bal('customer_receivable'));

        $svc = app(ReturnService::class);
        $r = $svc->create($o, [['order_item_id' => $o->items->first()->id, 'qty' => 2]], 'other', by: $this->admin);
        $r = $svc->receive($r, $wh->id, [], $this->admin);
        $this->assertSame(400.0, ReturnService::receivedFor($r->fresh()));
        try {
            $svc->complete($r->fresh(), 'cash', 900, posSessionId: $s->id);
            $this->fail('cannot refund more than the customer paid');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('paid only', $e->getMessage());
        }
        $svc->complete($r->fresh(), 'cash', 400, posSessionId: $s->id);
        $sum = app(PosService::class)->summary($s->fresh());
        $this->assertSame([400.0, 1000.0], [$sum['cash_refunds'], $sum['expected']]); // ১০০০ + ৪০০ − ৪০০
        $this->assertSame(0.0, $this->bal('customer_receivable'));                    // বাকি ৬০০-ও মুছে গেছে
    }

    public function test_shift_keeps_its_opening_time_and_a_returned_bill_has_no_due(): void
    {
        Modules::save(['pos' => true, 'returns' => true]);
        $wh = app(StockService::class)->defaultWarehouse();
        $t = PosTerminal::create(['name' => 'C1', 'warehouse_id' => $wh->id]);
        $p = Product::factory()->create(['price' => 2600, 'stock' => 10, 'cost_price' => 300]);
        $pos = app(PosService::class);
        $this->travelTo(now()->subHours(8)->startOfSecond());
        $s = $pos->openSession($t, $this->admin, 0);
        $opened = $s->fresh()->opened_at->toDateTimeString();
        $o = $pos->checkout($s, ['phone' => '01811000222', 'name' => 'Karim', 'items' => [['product_id' => $p->id, 'qty' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 3200]]], $this->admin);
        $this->travelBack();

        $svc = app(ReturnService::class);
        $r = $svc->receive($svc->create($o, [['order_item_id' => $o->items->first()->id, 'qty' => 1]], 'other', by: $this->admin), $wh->id, [], $this->admin);
        $this->assertSame(600.0, ReturnService::suggestedRefund($r->fresh())); // ২৬০০-র মাল রাখা, দিয়েছেন ৩২০০
        $this->actingAs($this->admin);
        Livewire::test(\App\Filament\Resources\ReturnRequestResource\Pages\ViewReturnRequest::class, ['record' => $r->id])
            ->assertActionHidden('receive')->assertActionVisible('complete')
            ->callAction('complete', ['method' => 'cash', 'amount' => 600])->assertActionHidden('complete');
        $this->assertSame('completed', $r->fresh()->status);
        $this->assertSame(0.0, \App\Filament\Resources\SaleResource::dueOf($o->fresh()));

        $pos->closeSession($s->fresh(), 3200);
        $this->assertSame($opened, $s->fresh()->opened_at->toDateTimeString());
    }

    // ---------------------------------------------------------------- HR

    public function test_hand_marked_holiday_is_paid_and_cuts_stop_at_the_salary(): void
    {
        $e = $this->emp();
        $hr = app(HrService::class);
        foreach ($hr->workingDates('2026-11-01', '2026-11-30') as $i => $d) {
            $hr->mark($e, $d, $i === 0 ? 'holiday' : 'present');
        }
        $run = app(PayrollService::class)->generate('2026-11', $this->admin);
        $p = $run->payslips()->first();
        $this->assertSame(0.0, (float) $p->absent_days);

        app(PayrollService::class)->update($p, ['other_deduction' => 50000]);
        $this->assertSame(0.0, (float) $p->fresh()->net);
        app(PayrollService::class)->approve($run->fresh());
        $this->assertSame([20000.0, 0.0], [(float) $p->fresh()->other_deduction, (float) $p->fresh()->net]); // Approve-এ যতটা কাটা গেছে
    }

    public function test_leave_limit_is_checked_again_on_approval(): void
    {
        $e = $this->emp();
        $t = LeaveType::create(['name' => 'Short', 'days_per_year' => 3, 'is_paid' => true, 'is_active' => true]);
        $hr = app(HrService::class);
        $a = $hr->requestLeave($e, $t->id, '2026-11-01', '2026-11-02');
        $b = $hr->requestLeave($e, $t->id, '2026-11-08', '2026-11-09');
        $hr->decideLeave($a, true, $this->admin);
        try {
            $hr->decideLeave($b, true, $this->admin);
            $this->fail('over the yearly limit');
        } catch (RuntimeException $x) {
            $this->assertStringContainsString('left this year', $x->getMessage());
        }
        $this->assertSame('pending', LeaveRequest::find($b->id)->status);
        $this->assertSame('rejected', $hr->decideLeave($b, false, $this->admin)->status);
    }

    // ---------------------------------------------------------------- পার্মিশন

    public function test_profile_photo_cannot_point_to_another_file(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('products/a.jpg', 'x');
        Storage::disk('public')->put('avatars/me.jpg', 'x');
        $u = $this->staff(User::ROLE_CASHIER);
        $u->forceFill(['avatar' => 'avatars/me.jpg'])->save();
        Livewire::actingAs($u)->test(MyProfile::class)->set('data.avatar', ['k' => 'products/a.jpg'])->call('save');
        $this->assertSame('avatars/me.jpg', $u->fresh()->avatar);
        Livewire::actingAs($u->fresh())->test(MyProfile::class)->set('data.avatar', [])->call('save');
        $this->assertNull($u->fresh()->avatar);
        Storage::disk('public')->assertExists('products/a.jpg');
        Storage::disk('public')->assertMissing('avatars/me.jpg');
    }

    public function test_advance_stays_on_the_draft_until_there_is_salary_to_cut_from(): void
    {
        $e = $this->emp();
        $a = \App\Models\SalaryAdvance::create(['employee_id' => $e->id, 'amount' => 5000, 'installment' => 5000, 'remaining' => 5000, 'given_on' => '2026-01-05', 'status' => 'open']);
        $svc = app(\App\Services\Hrm\PayrollService::class);
        $run = $svc->generate('2026-02', $this->admin);
        $p = $run->payslips()->first();
        $svc->update($p, ['absent_days' => 30]); // ভুলে পুরো মাস অনুপস্থিত
        $this->assertSame([0.0, 5000.0], [(float) $p->fresh()->net, (float) $p->fresh()->advance_deduction]);
        $svc->update($p->fresh(), ['absent_days' => 0]);
        $this->assertSame(15000.0, (float) $p->fresh()->net);
        $svc->update($p->fresh(), ['absent_days' => 27]); // ২০০০ বেতন থাকে: অগ্রিমে শুধু সেটুকুই কাটে
        $svc->approve($run->fresh());
        $this->assertSame([0.0, 2000.0, 3000.0], [(float) $p->fresh()->net, (float) $p->fresh()->advance_deduction, (float) $a->fresh()->remaining]);
    }

    public function test_update_keeps_an_open_stock_count_right(): void
    {
        $p = Product::factory()->create(['stock' => 8]);
        $s = app(StockService::class);
        $wh = $s->defaultWarehouse();
        $now = $s->qtyIn($wh->id, $p->id);
        $c = \App\Models\StockCount::create(['count_no' => 'SC-T1', 'warehouse_id' => $wh->id, 'status' => 'draft', 'count_date' => now()]);
        // আগের ভার্সনের মতো: system_qty গণনা শুরুর সময়ের, তারপর ২টা বিক্রি, গুনে মিলেছে
        $c->items()->create(['product_id' => $p->id, 'system_qty' => $now + 2, 'counted_qty' => $now]);
        (require database_path('migrations/2027_01_08_100000_flow_check_fixes.php'))->up();
        $s->completeCount($c->fresh());
        $this->assertSame($now, $s->qtyIn($wh->id, $p->id));
    }

    public function test_view_only_account_cannot_clear_attendance(): void
    {
        Modules::save(['hrm' => true]);
        $e = $this->emp();
        app(HrService::class)->mark($e, now()->toDateString(), 'present');
        rescue(fn () => Livewire::actingAs($this->staff(User::ROLE_SHAREHOLDER))->test(AttendanceSheet::class)->set('rows.'.$e->id.'.status', ''), report: false);
        $this->assertSame(1, Attendance::count());
        Livewire::actingAs($this->admin)->test(AttendanceSheet::class)->set('rows.'.$e->id.'.status', '');
        $this->assertSame(0, Attendance::count());
    }

    public function test_payroll_boxes_need_edit_and_salary_needs_payroll(): void
    {
        Modules::save(['hrm' => true]);
        $e = $this->emp();
        $run = app(PayrollService::class)->generate('2026-11', $this->admin);
        $p = $run->payslips()->first();

        $viewer = $this->only('payroll.view', 'employees.view');
        Livewire::actingAs($viewer)->test(ViewPayrollRun::class, ['record' => $run->id])->assertDontSeeHtml('.bonus"')
            ->set('edit.'.$p->id.'.bonus', 5000)->assertForbidden();
        $this->assertSame(0.0, (float) $p->fresh()->bonus);
        Livewire::actingAs($this->admin)->test(ViewPayrollRun::class, ['record' => $run->id])->set('edit.'.$p->id.'.bonus', 5000);
        $this->assertSame(5000.0, (float) $p->fresh()->bonus);

        // Employees আছে, Payroll নেই: বেতন দেখা যায় না, ব্রাউজার থেকে মেথড ডেকেও না
        $hr = $this->only('employees.view', 'employees.edit');
        Livewire::actingAs($hr)->test(ListEmployees::class)->assertTableColumnHidden('gross')->assertTableActionHidden('advance', $e)->assertDontSee('Monthly payroll');
        Livewire::actingAs($hr)->test(ViewEmployee::class, ['record' => $e->id])->assertOk()->set('tab', 'salary')->assertSet('tab', 'overview')
            ->call('payslips')->assertForbidden();
        Livewire::actingAs($this->admin)->test(ListEmployees::class)->assertTableColumnVisible('gross')->assertSee('Monthly payroll');
    }

    public function test_switches_inside_lists_need_the_edit_tick(): void
    {
        $b = Brand::create(['name' => 'Acme', 'slug' => 'acme', 'is_active' => true]);
        $key = Permissions::keyForModel(Brand::class);
        Livewire::actingAs($this->only($key.'.view'))->test(ListBrands::class)->call('updateTableColumnState', 'is_active', (string) $b->id, false);
        $this->assertTrue((bool) $b->fresh()->is_active);
        Livewire::actingAs($this->only($key.'.view', $key.'.edit'))->test(ListBrands::class)->call('updateTableColumnState', 'is_active', (string) $b->id, false);
        $this->assertFalse((bool) $b->fresh()->is_active);
    }

    public function test_employee_papers_move_out_of_the_open_folder(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        Storage::disk('public')->put('employees/docs/nid.jpg', 'secret');
        Storage::disk('public')->put('products/a.jpg', 'x');
        $e = $this->emp(['documents' => ['employees/docs/nid.jpg', 'products/a.jpg']]);
        $m = require database_path('migrations/2027_01_08_100000_flow_check_fixes.php');
        $m->up();
        $m->up(); // আবার চললেও সমস্যা নেই
        Storage::disk('public')->assertMissing('employees/docs/nid.jpg');
        Storage::disk('public')->assertExists('products/a.jpg');
        $this->assertSame('secret', Storage::disk('local')->get('employees/docs/nid.jpg'));
        $this->assertSame('employees/docs/nid.jpg', $e->fresh()->documents[0]);
    }

    // ---------------------------------------------------------------- ব্যাকআপ

    public function test_backup_keeps_private_papers_apart_and_never_deletes_the_last_copies(): void
    {
        $tmp = sys_get_temp_dir().'/nr-flow-'.getmypid();
        File::ensureDirectoryExists($tmp.'/app/backups');
        app()->useStoragePath($tmp);
        try {
            foreach (['app/private/employees/docs/nid.jpg', 'app/private/livewire-tmp/x.jpg', 'app/private/local-backups/db.gz', 'app/sync/node.json', 'app/public/products/a.jpg'] as $f) {
                File::ensureDirectoryExists(dirname("$tmp/$f"));
                file_put_contents("$tmp/$f", 'x');
            }
            foreach ([40, 39, 38, 37] as $d) {
                touch($f = "$tmp/app/backups/db-".now()->subDays($d)->format('Y-m-d_His').'.sql.gz', now()->subDays($d)->getTimestamp());
            }
            touch("$tmp/app/backups/db-half.sql.gz.part", now()->subDay()->getTimestamp());
            $cmd = new BackupRun;
            $call = fn (string $m, ...$a) => (new \ReflectionMethod($cmd, $m))->invoke($cmd, ...$a);

            $this->assertEqualsCanonicalizing(['private/employees/docs/nid.jpg', 'sync/node.json'], array_keys($call('privateFiles')));
            $this->assertSame(['products/a.jpg'], array_keys($call('publicFiles')));
            $zip = $call('zipFiles', "$tmp/app/backups/private-1.zip", $call('privateFiles'));
            $this->assertFileExists($zip);

            $call('prune', "$tmp/app/backups");
            $this->assertCount(3, glob("$tmp/app/backups/db-*.sql.gz")); // সব পুরনো, তবু শেষ ৩টা থাকে
            $this->assertFileDoesNotExist("$tmp/app/backups/db-half.sql.gz.part");

            // অর্ধেক লেখা ফাইল ব্যাকআপ বলে থাকে না
            file_put_contents("$tmp/h.part", gzencode('half'));
            try {
                BackupRun::finishGz("$tmp/h.part", "$tmp/h.gz", 999);
                $this->fail('half file accepted');
            } catch (RuntimeException) {
                $this->assertFileDoesNotExist("$tmp/h.gz");
            }
            file_put_contents("$tmp/h.part", gzencode('whole'));
            BackupRun::finishGz("$tmp/h.part", "$tmp/h.gz", 5);
            $this->assertFileExists("$tmp/h.gz");
        } finally {
            File::deleteDirectory($tmp);
        }
    }

    // ---------------------------------------------------------------- শাখার PC

    private function branch(string $name, string $code): array
    {
        $b = BranchResource::saveWith(null, ['name' => $name, 'code' => $code, 'staff' => []]);

        return [$b, Warehouse::withoutGlobalScope('branch')->where('branch_id', $b->id)->firstOrFail()];
    }

    public function test_branch_computer_can_receive_a_purchase_and_the_main_site_works_out_the_cost(): void
    {
        Modules::save(['branches' => true, 'inventory' => true, 'offline_sync' => true, 'purchases' => true]);
        Branches::flush();
        [$b, $wh] = $this->branch('Mirpur', 'MRP');
        $p = Product::factory()->create(['price' => 500, 'stock' => 10, 'cost_price' => 100]);
        $sup = Supplier::create(['name' => 'S1']);

        Node::fake(['role' => 'local', 'slot' => 2, 'branch_id' => $b->id, 'branch_code' => 'MRP', 'device_id' => 9]);
        Branches::flush();
        $this->actingAs($this->admin);
        $pu = Purchase::create(['purchase_no' => Purchase::nextNumber(), 'supplier_id' => $sup->id, 'purchase_date' => now(), 'status' => 'draft', 'subtotal' => 2000, 'total' => 2000, 'paid' => 0, 'branch_id' => $b->id]);
        $pu->items()->create(['product_id' => $p->id, 'description' => 'P', 'qty' => 10, 'unit_cost' => 200, 'line_total' => 2000]);
        app(StockService::class)->receivePurchase($pu->fresh('items'));
        $this->assertSame(10.0, app(StockService::class)->qtyIn($wh->id, $p->id));
        $this->assertSame(100.0, (float) $p->fresh()->cost_price); // PC পণ্য বদলায় না

        // মূল সাইটে মাল আসার লাইন পৌঁছালে গড় দাম: (১০×১০০ + ১০×২০০) ÷ ২০
        Node::fake(['role' => 'cloud', 'slot' => 1]);
        DB::table('products')->where('id', $p->id)->update(['stock' => 10]);
        (new Applier(9, $b->id))->apply([['t' => 'stock_movements', 'op' => 'u', 'id' => 900001, 'row' => ['id' => 900001, 'product_id' => $p->id, 'warehouse_id' => $wh->id,
            'qty' => 10, 'affects_total' => 1, 'stock_after' => 10, 'type' => 'purchase', 'unit_cost' => 200, 'created_at' => now()->toDateTimeString()]]]);
        $this->assertSame([150.0, 20.0], [(float) $p->fresh()->cost_price, (float) $p->fresh()->stock]);
        $this->assertDatabaseHas('sync_changes', ['tbl' => 'products', 'row_id' => $p->id]);
    }

    public function test_goods_sent_to_a_branch_with_its_own_computer_are_received_only_there(): void
    {
        Modules::save(['branches' => true, 'inventory' => true, 'offline_sync' => true]);
        Branches::flush();
        [$b, $wh] = $this->branch('Mirpur', 'MRP');
        [$b2, $wh2] = $this->branch('Dhanmondi', 'DHN');
        $p = Product::factory()->create(['stock' => 10]);
        $st = app(StockService::class);
        $ho = $st->defaultWarehouse()->id;
        $this->actingAs($this->admin);
        $make = function (int $to) use ($p, $ho) {
            $t = StockTransfer::create(['transfer_no' => 'TR-'.$to, 'from_warehouse_id' => $ho, 'to_warehouse_id' => $to, 'transfer_date' => now(), 'status' => 'draft']);
            $t->items()->create(['product_id' => $p->id, 'qty' => 2]);

            return $t;
        };
        Node::fake(['role' => 'cloud', 'slot' => 1]);
        DB::table('sync_devices')->insert(['name' => 'PC', 'branch_id' => $b->id, 'slot' => 2, 'is_active' => 1, 'paired_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        Capture::flush();

        $a = $st->sendTransfer($make($wh->id));
        foreach (['receiveTransfer', 'cancelTransfer'] as $m) {
            try {
                $st->{$m}($a);
                $this->fail($m.' must happen on the branch computer');
            } catch (RuntimeException) {
                $this->assertSame('in_transit', $a->fresh()->status);
            }
        }
        // যে শাখার PC নেই, সেখানে আগের মতো
        $this->assertSame('completed', $st->receiveTransfer($st->sendTransfer($make($wh2->id)))->status);
        $this->assertNotNull($b2);
    }

    public function test_branch_computer_cannot_delete_shared_rows_of_others(): void
    {
        Modules::save(['branches' => true, 'inventory' => true, 'offline_sync' => true]);
        Branches::flush();
        [$b] = $this->branch('Mirpur', 'MRP');
        $c = Customer::create(['name' => 'Karim', 'phone' => '01711111111']);
        Node::fake(['role' => 'cloud', 'slot' => 1]);
        $a = (new Applier(9, $b->id))->apply([['t' => 'customers', 'op' => 'd', 'id' => $c->id]]);
        $this->assertNotNull($c->fresh());
        $this->assertSame('not_allowed', $a->issues[0]['kind']);
    }

    // ---------------------------------------------------------------- SEO

    public function test_empty_pages_stay_out_of_google_and_the_feed_keeps_words_apart(): void
    {
        Page::create(['title' => ['en' => 'About'], 'slug' => 'about-x', 'content' => ['en' => '<p>Content coming soon.</p>'], 'is_active' => true]);
        Page::create(['title' => ['en' => 'Terms'], 'slug' => 'terms-x', 'content' => ['en' => '<p>Pay on delivery.</p>'], 'is_active' => true]);
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('/page/about-x')->assertSee('/page/terms-x');
        $this->assertTrue(Page::where('slug', 'about-x')->first()->isPlaceholder());
        $this->assertFalse(Page::where('slug', 'terms-x')->first()->isPlaceholder());
    }
}
