<?php

namespace Tests\Feature;

use App\Filament\Resources\BranchResource;
use App\Filament\Resources\DamageRecordResource;
use App\Filament\Resources\PaymentResource;
use App\Filament\Resources\PosSessionResource\Pages\ListPosSessions;
use App\Filament\Resources\PurchaseResource\Pages\ListPurchases;
use App\Filament\Resources\ShipmentResource;
use App\Filament\Resources\StockTransferResource\Pages\ListStockTransfers;
use App\Models\DamageRecord;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Shipment;
use App\Models\StockTransfer;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\ChartOfAccounts;
use App\Services\Inventory\PurchaseService;
use App\Services\Inventory\StockService;
use App\Services\Order\OrderService;
use App\Services\Report\DashboardData;
use App\Support\Branches;
use App\Support\Modules;
use App\Support\Permissions;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesSeeder;
use Filament\Actions\Action as PageAction;
use Filament\Tables\Actions\Action as TableAction;
use Filament\Tables\Actions\DeleteAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** অ্যাডমিনের পার্মিশন আর লুপহোল ঠিক করা (v1.39.7 অডিট) */
class AdminAuthzFixesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        app(ChartOfAccounts::class)->ensure();
        $this->owner = $this->admin(User::ROLE_SUPER_ADMIN);
    }

    private function admin(string ...$roles): User
    {
        $u = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $u->assignRole($roles);

        return $u;
    }

    private function order(?int $warehouseId = null): Order
    {
        $zone = DeliveryZone::firstOrCreate(['area_type' => 'inside_dhaka'], ['name' => ['en' => 'Dhaka'], 'charge' => 60, 'is_active' => true]);
        $p = Product::factory()->create(['stock' => 50]);
        if ($warehouseId) { // শাখার অর্ডার: শাখার গুদামে মাল লাগে (Multi-branch-এ স্টক যাচাই গুদাম ধরে)
            app(StockService::class)->adjust($p->id, null, $warehouseId, 5, 'test stock');
        }

        return app(OrderService::class)->place([
            'name' => 'Karim', 'phone' => '0171'.random_int(1000000, 9999999), 'address' => 'Mirpur 10, Dhaka',
            'delivery_zone_id' => $zone->id, 'items' => [['product_id' => $p->id, 'qty' => 1]],
        ], Order::SOURCE_PHONE, ['created_by' => auth()->id()]);
    }

    private function purchase(string $status): Purchase
    {
        $s = Supplier::create(['name' => 'Tangail Weavers']);

        return Purchase::create(['purchase_no' => 'PO-A-'.random_int(1000, 99999), 'supplier_id' => $s->id, 'purchase_date' => now(),
            'status' => $status, 'subtotal' => 1000, 'total' => 1000]);
    }

    public function test_in_transit_transfer_cannot_be_deleted_and_cancel_returns_goods(): void
    {
        Modules::save(['branches' => true, 'inventory' => true]);
        Branches::flush();
        $staff = $this->admin(User::ROLE_ORDER_STAFF);
        $b = BranchResource::saveWith(null, ['name' => 'Mirpur', 'code' => 'MRP', 'staff' => [$staff->id]]);
        $to = Warehouse::withoutGlobalScope('branch')->where('branch_id', $b->id)->firstOrFail();
        $from = Branches::onlineWarehouse();
        $s = app(StockService::class);
        $p = Product::factory()->create(['stock' => 10]);

        $this->actingAs($this->owner);
        $t = StockTransfer::create(['transfer_no' => StockTransfer::nextNumber(), 'from_warehouse_id' => $from->id, 'to_warehouse_id' => $to->id, 'transfer_date' => now()]);
        $t->items()->create(['product_id' => $p->id, 'qty' => 4]);
        $s->sendTransfer($t);
        $t = $t->fresh(); // sendTransfer নিজের কপিতে status বদলায়
        $this->assertSame(6.0, $s->qtyIn($from->id, $p->id));

        Livewire::test(ListStockTransfers::class)
            ->assertTableActionHidden('delete', $t)
            ->assertTableActionVisible('cancelReturn', $t)
            ->callTableAction('cancelReturn', $t);

        $this->assertSame('cancelled', $t->fresh()->status);
        $this->assertSame(10.0, $s->qtyIn($from->id, $p->id)); // মাল ফেরত
        $this->assertSame(0.0, $s->qtyIn($to->id, $p->id));
        $this->assertSame(10.0, (float) $p->fresh()->stock);
        Livewire::test(ListStockTransfers::class)->assertTableActionVisible('delete', $t->fresh()); // বাতিল হলে মুছা যায়
    }

    public function test_received_or_cancelled_purchase_cannot_be_edited_by_url(): void
    {
        Modules::save(['purchases' => true]);
        $this->actingAs($this->owner);
        $this->get('/admin/purchases/'.$this->purchase(Purchase::DRAFT)->id.'/edit')->assertOk();
        $this->get('/admin/purchases/'.$this->purchase(Purchase::RECEIVED)->id.'/edit')->assertForbidden();
        $this->get('/admin/purchases/'.$this->purchase(Purchase::CANCELLED)->id.'/edit')->assertForbidden();
    }

    public function test_paid_purchase_cannot_be_cancelled_or_deleted(): void
    {
        Modules::save(['purchases' => true]);
        $this->actingAs($this->owner);
        $p = $this->purchase(Purchase::ORDERED);
        app(PurchaseService::class)->pay($p, 300, null, null, $this->owner);

        Livewire::test(ListPurchases::class)->callTableAction('cancel', $p);
        $this->assertSame(Purchase::ORDERED, $p->fresh()->status);

        // টাকা দেয়া Draft → মুছা যায় না
        $d = $this->purchase(Purchase::DRAFT);
        app(PurchaseService::class)->pay($d, 100, null, null, $this->owner);
        Livewire::test(ListPurchases::class)->callTableAction('delete', $d);
        $this->assertNotNull(Purchase::find($d->id));

        // টাকা না দেয়া → বাতিল হয়; বাতিল পারচেজে আর টাকা দেয়া যায় না
        $free = $this->purchase(Purchase::ORDERED);
        Livewire::test(ListPurchases::class)->callTableAction('cancel', $free);
        $this->assertSame(Purchase::CANCELLED, $free->fresh()->status);
        $this->expectException(\RuntimeException::class);
        app(PurchaseService::class)->pay($free->fresh(), 100);
    }

    public function test_custom_actions_named_like_standard_ones_are_not_exempt(): void
    {
        $this->assertTrue(Permissions::isStandardAction(DeleteAction::make()));
        $this->assertFalse(Permissions::isStandardAction(TableAction::make('delete')->action(fn () => null)));
        $this->assertFalse(Permissions::isStandardAction(TableAction::make('cancel')->action(fn () => null)));
        $this->assertFalse(Permissions::isStandardAction(PageAction::make('cancel')->action(fn () => null)));
        // পেজের ফর্ম-বাটন (Save/Cancel) ছাড় পায়
        $this->assertTrue(Permissions::isStandardAction(PageAction::make('save')->submit('save')));
        $this->assertTrue(Permissions::isStandardAction(PageAction::make('cancel')->alpineClickHandler('history.back()')));

        // শুধু দেখার টিক থাকলে পারচেজ বাতিল বাটন নেই
        Modules::save(['purchases' => true]);
        Role::create(['name' => 'PO viewer', 'guard_name' => 'web'])->givePermissionTo('purchases.view');
        $p = $this->purchase(Purchase::ORDERED);
        Livewire::actingAs($this->admin('PO viewer'))->test(ListPurchases::class)->assertTableActionHidden('cancel', $p);
        Livewire::actingAs($this->owner)->test(ListPurchases::class)->assertTableActionVisible('cancel', $p);
    }

    public function test_invoice_needs_order_permission_and_riders_see_only_their_parcels(): void
    {
        $this->actingAs($this->owner);
        $o = $this->order();
        $other = $this->order();

        $this->actingAs($this->admin(User::ROLE_ORDER_STAFF))->get('/admin/invoices?ids='.$o->id)->assertOk();
        Role::create(['name' => 'Catalog only', 'guard_name' => 'web'])->givePermissionTo('products.view');
        $this->actingAs($this->admin('Catalog only'))->get('/admin/invoices?ids='.$o->id)->assertForbidden();

        Modules::save(['riders' => true]);
        $rider = $this->admin(User::ROLE_RIDER);
        Shipment::create(['order_id' => $o->id, 'courier' => Shipment::RIDER, 'rider_id' => $rider->id, 'cod_amount' => 100, 'sent_at' => now()]);
        $this->actingAs($rider)->get('/admin/invoices?ids='.$o->id)->assertOk();
        $this->actingAs($rider)->get('/admin/invoices?ids='.$other->id)->assertNotFound();
    }

    public function test_shipments_payments_and_damage_are_scoped_to_the_staff_branch(): void
    {
        Modules::save(['branches' => true, 'inventory' => true, 'returns' => true]);
        Branches::flush();
        $this->actingAs($this->owner);
        $online = Branches::onlineWarehouse(); // Head office-এর অনলাইন গুদাম আগে থেকেই থাকে
        $hoOrder = $this->order();
        $staff = $this->admin(User::ROLE_ORDER_STAFF); // Manager-এর ডিফল্টে "সব শাখা দেখা" অনুমতি আছে
        $b = BranchResource::saveWith(null, ['name' => 'Mirpur', 'code' => 'MRP', 'staff' => [$staff->id]]);
        $wh = Warehouse::withoutGlobalScope('branch')->where('branch_id', $b->id)->firstOrFail();
        $this->actingAs($staff);
        Branches::flush();
        $mine = $this->order($wh->id);
        $this->assertSame($b->id, (int) $mine->branch_id);

        $sh = [Shipment::create(['order_id' => $hoOrder->id, 'courier' => 'pathao', 'cod_amount' => 1, 'sent_at' => now()])->id,
            Shipment::create(['order_id' => $mine->id, 'courier' => 'pathao', 'cod_amount' => 1, 'sent_at' => now()])->id];
        $pay = [Payment::create(['order_id' => $hoOrder->id, 'method' => 'bkash_pgw', 'amount' => 1, 'status' => 'completed'])->id,
            Payment::create(['order_id' => $mine->id, 'method' => 'bkash_pgw', 'amount' => 1, 'status' => 'completed'])->id];
        $p = Product::factory()->create();
        $dmg = [DamageRecord::create(['damage_no' => 'DM-1', 'product_id' => $p->id, 'warehouse_id' => $online->id, 'qty' => 1, 'source' => 'warehouse', 'reason' => 'broken', 'status' => 'written_off'])->id,
            DamageRecord::create(['damage_no' => 'DM-2', 'product_id' => $p->id, 'warehouse_id' => $wh->id, 'qty' => 1, 'source' => 'warehouse', 'reason' => 'broken', 'status' => 'written_off'])->id];

        $this->assertSame([$sh[1]], ShipmentResource::getEloquentQuery()->pluck('id')->all());
        $this->assertSame([$pay[1]], PaymentResource::getEloquentQuery()->pluck('id')->all());
        $this->assertSame([$dmg[1]], DamageRecordResource::getEloquentQuery()->pluck('id')->all());

        $this->actingAs($this->owner);
        $this->assertCount(2, ShipmentResource::getEloquentQuery()->get());
    }

    public function test_dealer_page_follows_dealer_permission(): void
    {
        Modules::save(['wholesale' => true]);
        Role::create(['name' => 'Dealer desk', 'guard_name' => 'web'])->givePermissionTo('dealers.view');
        $this->actingAs($this->admin('Dealer desk'))->get('/admin/dealers')->assertOk();
        Role::create(['name' => 'Customer desk', 'guard_name' => 'web'])->givePermissionTo('customers.view');
        $this->actingAs($this->admin('Customer desk'))->get('/admin/dealers')->assertForbidden();
    }

    public function test_cashier_filter_lists_only_visible_staff(): void
    {
        Modules::save(['pos' => true]);
        $this->actingAs($this->owner);
        $dev = User::factory()->create(['type' => User::TYPE_ADMIN, 'is_developer' => true, 'name' => 'Hidden Dev']);
        $cust = User::factory()->create(['type' => 'customer', 'name' => 'Some Customer']);
        $filter = Livewire::test(ListPosSessions::class)->instance()->getTable()->getFilter('user_id');
        $ids = $filter->getRelationshipQuery()->pluck('id')->all();
        $this->assertContains($this->owner->id, $ids);
        $this->assertNotContains($dev->id, $ids);
        $this->assertNotContains($cust->id, $ids);
    }

    public function test_previous_month_comparison_stops_at_the_end_of_a_short_month(): void
    {
        CarbonImmutable::setTestNow('2027-03-31 10:00:00');
        [, , $pf, $pt] = DashboardData::period('month');
        $this->assertSame('2027-02-01', $pf->toDateString());
        $this->assertSame('2027-02-28 23:59:59', $pt->format('Y-m-d H:i:s'));

        CarbonImmutable::setTestNow('2027-03-15 10:00:00');
        [, , , $pt] = DashboardData::period('month');
        $this->assertSame('2027-02-15', $pt->toDateString());
        CarbonImmutable::setTestNow();
    }
}
