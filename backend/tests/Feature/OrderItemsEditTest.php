<?php

namespace Tests\Feature;

use App\Filament\Resources\OrderResource\Pages\EditOrder;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Order\OrderService;
use App\Services\Order\OrderStatusService;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** অর্ডারের পণ্য/পরিমাণ/দাম বদলানো (v1.32.1 — মালিক 2026-12-20: "শুধু কাস্টমারের তথ্য বদলানো যায়") */
class OrderItemsEditTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_changes_products_qty_and_price_before_courier(): void
    {
        $this->seed(RolesSeeder::class);
        $mgr = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $mgr->assignRole(User::ROLE_MANAGER);
        $zone = DeliveryZone::create(['name' => ['en' => 'Dhaka'], 'area_type' => 'inside_dhaka', 'charge' => 60, 'is_active' => true]);
        $a = Product::factory()->create(['price' => 500, 'sale_price' => null, 'stock' => 10]);
        $b = Product::factory()->create(['price' => 300, 'sale_price' => null, 'stock' => 10]);
        $o = app(OrderService::class)->place(['name' => 'Kamal', 'phone' => '01722000111', 'address' => 'House 4, Road 8, Banani, Dhaka',
            'delivery_zone_id' => $zone->id, 'items' => [['product_id' => $a->id, 'qty' => 1]]], Order::SOURCE_WEBSITE);
        $o = app(OrderStatusService::class)->change($o->fresh(), Order::CONFIRMED);
        $this->assertEquals(9, $a->fresh()->stock);

        \Filament\Forms\Components\Repeater::fake(); // টেস্টে সারির key সংখ্যা (UUID নয়)
        // Edit Order পাতায় সব একসাথে: A ×3, B ×2 দাম ২৫০ (হাতে দেয়া), নাম বদল, ছাড় ১০০
        Livewire::actingAs($mgr, 'web')->test(EditOrder::class, ['record' => $o->getRouteKey()])
            ->assertFormSet(['lines' => [['item' => (string) $a->id, 'qty' => 1.0, 'unit_price' => 500.0]]])
            ->fillForm(['name' => 'Kamal Uddin', 'discount' => 100, 'lines' => [
                ['item' => (string) $a->id, 'qty' => 3, 'unit_price' => 500],
                ['item' => (string) $b->id, 'qty' => 2, 'unit_price' => 250],
            ]])->call('save')->assertHasNoFormErrors();

        $o->refresh();
        $this->assertCount(2, $o->items);
        $this->assertSame('Kamal Uddin', $o->name);
        $this->assertEquals(2000, $o->subtotal);
        $this->assertEquals(1960, $o->total);
        $this->assertEquals(1960, $o->cod_amount);
        $this->assertEquals(7, $a->fresh()->stock);
        $this->assertEquals(8, $b->fresh()->stock);
        $this->assertTrue($o->histories()->where('note', 'like', 'Products changed%')->exists());

        // B বাদ → স্টক ফেরত
        app(\App\Services\Order\OrderItemsEditor::class)->update($o, [['product_id' => $a->id, 'qty' => 1]], $mgr);
        $this->assertEquals(9, $a->fresh()->stock);
        $this->assertEquals(10, $b->fresh()->stock);
        $this->assertEquals(460, $o->fresh()->total); // ছাড় ১০০ থাকে

        // কুরিয়ারে গেলে (Shipped) আর বদলানো যায় না
        $o = app(OrderStatusService::class)->change($o->fresh(), Order::SHIPPED);
        $this->expectException(\RuntimeException::class);
        app(\App\Services\Order\OrderItemsEditor::class)->update($o, [['product_id' => $a->id, 'qty' => 5]], $mgr);
    }
}
