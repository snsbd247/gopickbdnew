<?php

namespace Tests\Feature;

use App\Filament\Resources\ProductBatchResource\Pages\ListProductBatches;
use App\Models\DamageRecord;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Purchase;
use App\Models\StockTransfer;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\Batches;
use App\Services\Inventory\PurchaseReturnService;
use App\Services\Inventory\StockService;
use App\Services\Order\CheckoutException;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** ব্যাচ আর মেয়াদ সব নড়াচড়ায় মেলে (plan.md §১৪.ঠ-৩) */
class BatchTrackingTest extends TestCase
{
    use RefreshDatabase;

    private User $mgr;

    private StockService $s;

    private Product $p;

    private int $wh;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Modules::save(['inventory' => true, 'accounting' => true, 'returns' => true, 'purchases' => true]);
        $this->mgr = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $this->mgr->assignRole(User::ROLE_MANAGER);
        $this->actingAs($this->mgr, 'web');
        $this->s = app(StockService::class);
        $this->wh = $this->s->defaultWarehouse()->id;
        $this->p = Product::factory()->create(['name' => 'Face Cream', 'price' => 200, 'sale_price' => null, 'cost_price' => 100, 'stock' => 0, 'track_batches' => true]);
    }

    private function buy(string $batch, ?string $expiry, float $qty): Purchase
    {
        $sup = Supplier::firstOrCreate(['name' => 'Square'], ['phone' => '01711000222']);
        $po = Purchase::create(['purchase_no' => 'P-'.$batch, 'supplier_id' => $sup->id, 'warehouse_id' => $this->wh, 'purchase_date' => now()->toDateString(),
            'subtotal' => $qty * 100, 'total' => $qty * 100, 'paid' => 0, 'status' => 'received']);
        $po->items()->create(['product_id' => $this->p->id, 'description' => 'Face Cream', 'qty' => $qty, 'unit_cost' => 100, 'line_total' => $qty * 100, 'batch_no' => $batch, 'expiry_date' => $expiry]);
        $this->s->receivePurchase($po->load('items'));

        return $po;
    }

    private function left(string $batch, ?int $wh = null): float
    {
        return (float) ProductBatch::where('batch_no', $batch)->where('warehouse_id', $wh ?? $this->wh)->sum('qty_left');
    }

    private function order(float $qty): Order
    {
        $o = Order::create(['order_no' => 'T-'.uniqid(), 'name' => 'A', 'phone' => '01811000333', 'address' => 'Dhaka', 'customer_id' => \App\Models\Customer::firstOrCreate(['phone' => '01811000333'], ['name' => 'A'])->id, 'subtotal' => 200 * $qty, 'total' => 200 * $qty, 'cod_amount' => 200 * $qty,
            'status' => Order::PENDING, 'payment_method' => 'cod', 'source' => 'website', 'warehouse_id' => $this->wh]);
        $o->items()->create(['product_id' => $this->p->id, 'product_name' => 'Face Cream', 'unit_price' => 200, 'qty' => $qty, 'line_total' => 200 * $qty]);

        return $o->load('items');
    }

    public function test_sale_takes_fresh_batches_first_and_cancel_puts_them_back(): void
    {
        $this->buy('OLD', now()->subDays(5)->toDateString(), 4);
        $this->buy('SOON', now()->addDays(20)->toDateString(), 3);
        $this->buy('LATE', now()->addYear()->toDateString(), 5);
        $o = $this->order(5);
        $this->s->sellOrder($o);
        $this->assertSame([4.0, 0.0, 3.0], [$this->left('OLD'), $this->left('SOON'), $this->left('LATE')]);
        $b = app(Batches::class)->forOrderItems([$o->items[0]->id])[$o->items[0]->id];
        $this->assertSame([['SOON', 3.0], ['LATE', 2.0]], array_map(fn ($x) => [$x['no'], $x['qty']], $b));
        $this->s->unsellOrder($o);
        $this->assertSame([4.0, 3.0, 5.0], [$this->left('OLD'), $this->left('SOON'), $this->left('LATE')]);
        $this->assertSame([], app(Batches::class)->forOrderItems([$o->items[0]->id]));
    }

    public function test_expired_stock_is_not_sold_when_blocked(): void
    {
        $this->buy('OLD', now()->subDay()->toDateString(), 4);
        $this->buy('OK', now()->addMonth()->toDateString(), 2);
        $this->s->sellOrder($this->order(3)); // ডিফল্ট: আটকায় না, আগের মতো
        $this->assertSame([3.0, 0.0], [$this->left('OLD'), $this->left('OK')]);

        app(SettingsRepository::class)->set(Batches::BLOCK, '1');
        $this->buy('NEW', null, 2);
        $this->s->sellOrder($this->order(2));
        $this->assertSame([3.0, 0.0], [$this->left('OLD'), $this->left('NEW')]);
        try {
            $this->s->sellOrder($this->order(1));
            $this->fail('Expired stock was sold.');
        } catch (CheckoutException $e) {
            $this->assertStringContainsString('expiry', $e->getMessage());
        }
        $this->assertEquals(3, $this->p->fresh()->stock);
    }

    public function test_transfer_moves_the_batch_and_back(): void
    {
        $this->buy('B1', now()->addMonth()->toDateString(), 6);
        $two = Warehouse::create(['name' => 'Shop', 'code' => 'SHOP', 'branch_id' => \App\Support\Branches::headOfficeId()]);
        $t = StockTransfer::create(['transfer_no' => 'TR-1', 'from_warehouse_id' => $this->wh, 'to_warehouse_id' => $two->id, 'transfer_date' => now()->toDateString()]);
        $t->items()->create(['product_id' => $this->p->id, 'qty' => 4]);
        $this->s->completeTransfer($t);
        $this->assertSame([2.0, 4.0], [$this->left('B1'), $this->left('B1', $two->id)]);
        $this->assertSame(now()->addMonth()->toDateString(), ProductBatch::where('warehouse_id', $two->id)->sole()->expiry_date->toDateString());

        $t2 = StockTransfer::create(['transfer_no' => 'TR-2', 'from_warehouse_id' => $two->id, 'to_warehouse_id' => $this->wh, 'transfer_date' => now()->toDateString()]);
        $t2->items()->create(['product_id' => $this->p->id, 'qty' => 1]);
        $this->s->completeTransfer($t2);
        $this->assertSame([3.0, 3.0], [$this->left('B1'), $this->left('B1', $two->id)]);
        $this->assertSame(2, ProductBatch::count());

        $t3 = StockTransfer::create(['transfer_no' => 'TR-3', 'from_warehouse_id' => $this->wh, 'to_warehouse_id' => $two->id, 'transfer_date' => now()->toDateString()]);
        $t3->items()->create(['product_id' => $this->p->id, 'qty' => 2]);
        $this->s->sendTransfer($t3);
        $this->assertSame(1.0, $this->left('B1'));
        $this->s->cancelTransfer($t3);
        $this->assertSame([3.0, 3.0], [$this->left('B1'), $this->left('B1', $two->id)]);
    }

    public function test_supplier_return_uses_that_purchase_and_count_takes_the_oldest(): void
    {
        $this->buy('A', now()->addDays(10)->toDateString(), 5);
        $po = $this->buy('B', now()->addYear()->toDateString(), 5);
        app(PurchaseReturnService::class)->create($po, [['purchase_item_id' => $po->items[0]->id, 'qty' => 2]]);
        $this->assertSame([5.0, 3.0], [$this->left('A'), $this->left('B')]);
        $this->s->move($this->p->id, null, $this->wh, -1, 'count');
        $this->assertSame([4.0, 3.0], [$this->left('A'), $this->left('B')]);
        $this->s->move($this->p->id, null, $this->wh, 2, 'count'); // উৎস অজানা → ব্যাচ ছাড়া মাল
        $this->assertSame([4.0, 3.0], [$this->left('A'), $this->left('B')]);
    }

    public function test_page_corrects_writes_off_and_shows_mismatch(): void
    {
        $this->buy('X', now()->subMonth()->toDateString(), 5);
        $x = ProductBatch::sole();
        $x->forceFill(['qty_left' => 8])->save(); // পুরনো ভুল হিসাব
        $page = Livewire::test(ListProductBatches::class)->assertOk()->call('nrSetCard', 'mismatch')->assertCanSeeTableRecords([$x]);
        $page->callTableAction('correct', $x, ['qty' => 9])->assertNotified();
        $this->assertSame(8.0, $x->fresh()->qty_left);
        $page->callTableAction('correct', $x, ['qty' => 5]);
        $this->assertSame([5.0, 5], [$x->fresh()->qty_left, (int) $this->p->fresh()->stock]);
        $page->call('nrSetCard', 'expired')->callTableAction('writeoff', $x, ['qty' => 2, 'reason' => 'expired', 'status' => 'written_off'])->assertHasNoTableActionErrors();
        $this->assertSame([3.0, 3], [$x->fresh()->qty_left, (int) $this->p->fresh()->stock]);
        $this->assertSame('expired', DamageRecord::sole()->reason);
        $page->callAction('expirySetting', ['block' => true]);
        $this->assertTrue(Batches::blocksExpired());
    }
}
