<?php

namespace Tests\Feature;

use App\Filament\Pages\VatMushak;
use App\Models\Customer;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Courier\CourierManager;
use App\Services\Order\OrderService;
use App\Services\Order\OrderStatusService;
use App\Services\Settings\SettingsRepository;
use App\Services\Vat\Mushak;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** VAT Mushak (মডিউল vat_mushak, মালিক 2026-12-20 "৩টা একসাথে") */
class VatMushakTest extends TestCase
{
    use RefreshDatabase;

    public function test_tax_invoice_registers_and_return_figures(): void
    {
        $this->seed(RolesSeeder::class);
        $mgr = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $mgr->assignRole(User::ROLE_MANAGER);
        $s = app(SettingsRepository::class);
        $s->set('tax.vat_enabled', '1');
        $s->set('tax.vat_rate', '15');
        $s->set('tax.vat_inclusive', '0'); // VAT দামের উপরে যোগ
        $zone = DeliveryZone::create(['name' => ['en' => 'Dhaka'], 'area_type' => 'inside_dhaka', 'charge' => 60, 'is_active' => true]);
        $p = Product::factory()->create(['price' => 1000, 'sale_price' => null, 'stock' => 10]);
        $o = app(OrderService::class)->place(['name' => 'Karim', 'phone' => '01711000222', 'address' => 'Shop 4, Motijheel, Dhaka',
            'delivery_zone_id' => $zone->id, 'items' => [['product_id' => $p->id, 'qty' => 2]]], Order::SOURCE_WEBSITE);
        $this->assertEquals(300, $o->vat_amount);
        $this->assertEquals(2360, $o->total);
        Customer::where('phone', '01711000222')->update(['business_name' => 'Karim Traders', 'bin' => '000123456-0101']);
        $st = app(OrderStatusService::class);
        $st->change($o->fresh(), Order::CONFIRMED);
        app(CourierManager::class)->send($o->fresh(), 'manual', ['courier_name' => 'Local', 'tracking_code' => 'L-1'], $mgr);
        $st->change($o->fresh(), Order::DELIVERED);

        $sup = Supplier::create(['name' => 'Fabric House', 'bin' => '000999888-0202']);
        Purchase::create(['purchase_no' => 'PO-1', 'supplier_id' => $sup->id, 'supplier_invoice' => 'FH-77', 'purchase_date' => now()->toDateString(),
            'status' => Purchase::RECEIVED, 'subtotal' => 1150, 'total' => 1150, 'vat_amount' => 150, 'received_at' => now()]);

        // মডিউল বন্ধ: পাতা আর 6.3 নেই
        $this->actingAs($mgr, 'web')->get(VatMushak::getUrl())->assertForbidden();
        $this->actingAs($mgr, 'web')->get(route('admin.print', ['type' => 'mushak63', 'id' => $o->id]))->assertNotFound();

        Modules::save(['vat_mushak' => true]);
        $s->set(Mushak::BIN, '004455667-0101');
        $sum = app(Mushak::class)->summary(now()->startOfMonth(), now()->endOfMonth());
        $this->assertEquals(['sales_value' => 2000, 'output_vat' => 300, 'purchase_value' => 1000, 'input_vat' => 150, 'payable' => 150],
            array_intersect_key($sum, array_flip(['sales_value', 'output_vat', 'purchase_value', 'input_vat', 'payable'])));
        $line = Mushak::lines($o->fresh())[0];
        $this->assertEquals([2000, 15, 300, 2300], [$line['value'], $line['rate'], $line['vat'], $line['total']]);

        $this->actingAs($mgr, 'web')->get(route('admin.print', ['type' => 'mushak63', 'id' => $o->id]))->assertOk()
            ->assertSee(['TAX INVOICE (MUSHAK-6.3)', '004455667-0101', 'Karim Traders', 'BIN 000123456-0101', $o->order_no]);
        $this->actingAs($mgr, 'web')->get(VatMushak::getUrl())->assertOk()->assertSee(['VAT Mushak', 'VAT to pay', '004455667-0101']);
        Livewire::actingAs($mgr, 'web')->test(VatMushak::class)->set('tab', 'sales')->assertSee([$o->order_no, '000123456-0101'])
            ->set('tab', 'purchases')->assertSee(['FH-77', 'Fabric House'])
            ->call('csv', 'purchases')->assertFileDownloaded('mushak-6.1-purchases-'.now()->format('Y-m').'.csv');
        // আগের মাসে কিছু নেই
        Livewire::actingAs($mgr, 'web')->test(VatMushak::class)->set('month', now()->subMonths(2)->format('Y-m'))->set('tab', 'sales')->assertSee('No delivered sales this month.');
    }
}
