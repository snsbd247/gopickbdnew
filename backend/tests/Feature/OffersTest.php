<?php

namespace Tests\Feature;

use App\Filament\Resources\OfferResource\Pages\ManageOffers;
use App\Models\Coupon;
use App\Models\DeliveryZone;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Inventory\StockService;
use App\Services\Order\PriceCalculator;
use App\Services\Sales\StoreSales;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** অফার: Flash sale, BOGO, Combo, Free gift (মডিউল offers, plan.md §১৪.ট-২) */
class OffersTest extends TestCase
{
    use RefreshDatabase;

    private DeliveryZone $zone;

    private User $mgr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->zone = DeliveryZone::create(['name' => ['en' => 'Inside Dhaka'], 'area_type' => 'inside_dhaka', 'charge' => 60, 'is_active' => true]);
        $this->mgr = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $this->mgr->assignRole(User::ROLE_MANAGER);
    }

    private function product(float $price, float $stock = 50): Product
    {
        return Product::factory()->create(['price' => $price, 'sale_price' => null, 'stock' => $stock, 'has_variants' => false]);
    }

    private function quote(array $items, ?string $coupon = null): array
    {
        return $this->postJson('/api/cart/quote', ['items' => $items, 'delivery_zone_id' => $this->zone->id, 'coupon' => $coupon])->assertOk()->json();
    }

    private function order(array $items, string $phone = '01811000222'): Order
    {
        $no = $this->postJson('/api/checkout', ['name' => 'Buyer', 'phone' => $phone, 'address' => 'House 4, Road 2, Dhanmondi', 'delivery_zone_id' => $this->zone->id,
            'payment_method' => 'cod', 'items' => $items])->assertCreated()->json('order_no');

        return Order::where('order_no', $no)->sole();
    }

    public function test_flash_sale_price_limit_and_module_off(): void
    {
        $p = $this->product(1000);
        $o = Offer::create(['name' => 'Midnight sale', 'type' => Offer::FLASH, 'is_active' => true, 'product_id' => $p->id, 'price' => 700,
            'limit_qty' => 3, 'ends_at' => now()->addHours(5), 'allow_coupon' => true]);

        // মডিউল বন্ধ → সাধারণ দাম
        $this->assertEquals(1000, $this->quote([['product_id' => $p->id, 'qty' => 1]])['lines'][0]['unit_price']);
        Modules::save(['offers' => true]);

        $q = $this->quote([['product_id' => $p->id, 'qty' => 2]]);
        $this->assertEquals(700, $q['lines'][0]['unit_price']);
        $this->assertEquals(1000, $q['lines'][0]['flash_was']);
        $this->assertEquals(1400, $q['subtotal']);
        $this->assertSame('Midnight sale', $q['offers'][0]['name']);

        // পণ্যের কার্ডে flash
        $this->getJson('/api/products/'.$p->slug)->assertOk()->assertJsonPath('data.flash.price', 700)->assertJsonPath('data.flash.left', 3);

        $order = $this->order([['product_id' => $p->id, 'qty' => 2]]);
        $this->assertEquals(1400, $order->subtotal);
        $this->assertSame($o->id, $order->items()->value('offer_id'));
        $this->assertEquals(2, $o->fresh()->sold_qty);
        $this->assertSame(1, $o->fresh()->orders_count);

        // বাকি ১ পিস: ২টা চাইলে সাধারণ দাম; ১টা চাইলে flash
        $this->assertEquals(1000, $this->quote([['product_id' => $p->id, 'qty' => 2]])['lines'][0]['unit_price']);
        $this->assertEquals(700, $this->quote([['product_id' => $p->id, 'qty' => 1]])['lines'][0]['unit_price']);

        // সময় শেষ → সাধারণ দাম
        $this->travel(6)->hours();
        app(\App\Services\Marketing\Offers::class)->flush();
        $this->assertEquals(1000, $this->quote([['product_id' => $p->id, 'qty' => 1]])['lines'][0]['unit_price']);

        // ল্যান্ডিং পেজ/পুরনো ডাক (offers: null) → অফার নয়
        $this->travelBack();
        app(\App\Services\Marketing\Offers::class)->flush();
        $q = app(PriceCalculator::class)->quote([['product_id' => $p->id, 'qty' => 1]], $this->zone->id);
        $this->assertEquals(1000, $q['lines'][0]['unit_price']);
    }

    public function test_bogo_combo_gift_and_coupon_rule(): void
    {
        Modules::save(['offers' => true]);
        $tee = $this->product(500);
        $cap = $this->product(300);
        $bag = $this->product(800);
        $gift = $this->product(150, 5);
        Offer::create(['name' => 'Buy 2 get 1', 'type' => Offer::BOGO, 'is_active' => true, 'product_id' => $tee->id, 'buy_qty' => 2, 'get_qty' => 1, 'percent' => 100, 'allow_coupon' => true]);
        Offer::create(['name' => 'Cap + bag', 'type' => Offer::COMBO, 'is_active' => true, 'price' => 900, 'allow_coupon' => false,
            'items' => [['product_id' => $cap->id, 'qty' => 1], ['product_id' => $bag->id, 'qty' => 1]]]);
        Offer::create(['name' => 'Free keyring', 'type' => Offer::GIFT, 'is_active' => true, 'reward_product_id' => $gift->id, 'get_qty' => 1, 'min_amount' => 1500, 'allow_coupon' => true]);
        Coupon::create(['code' => 'EID10', 'type' => 'percent', 'value' => 10, 'is_active' => true]);

        // BOGO: ৩টা টি-শার্ট = ১টা ফ্রি (৫০০ ছাড়); ১৫০০−৫০০ = ১০০০ < ১৫০০ → গিফট নয়
        $q = $this->quote([['product_id' => $tee->id, 'qty' => 3]], 'EID10');
        $this->assertEquals(1500, $q['subtotal']);
        $this->assertEquals(500, $q['offer_discount']);
        $this->assertEquals(500 + 100, $q['discount']); // কুপন অফারের পরের দামে: ১০০০×১০%
        $this->assertCount(1, $q['lines']);

        // ৬টা = ২টা ফ্রি + গিফট (৩০০০−১০০০ = ২০০০ ≥ ১৫০০)
        $q = $this->quote([['product_id' => $tee->id, 'qty' => 6]]);
        $this->assertEquals(1000, $q['offer_discount']);
        $giftLine = collect($q['lines'])->firstWhere('gift', true);
        $this->assertNotNull($giftLine);
        $this->assertEquals(0, $giftLine['line_total']);

        // Combo: ক্যাপ+ব্যাগ ১১০০ → ৯০০; এই অফারে কুপন চলে না
        $q = $this->postJson('/api/cart/quote', ['items' => [['product_id' => $cap->id, 'qty' => 1], ['product_id' => $bag->id, 'qty' => 1]],
            'delivery_zone_id' => $this->zone->id, 'coupon' => 'EID10'])->assertOk()->json();
        $this->assertEquals(200, $q['offer_discount']);
        $this->assertEquals(200, $q['discount']);

        // অর্ডার: গিফট লাইন ৳০, স্টক কমে, অফারের হিসাব
        $order = $this->order([['product_id' => $tee->id, 'qty' => 6]]);
        $this->assertEquals(1000, $order->offer_discount);
        $this->assertEquals(3000 - 1000 + 60, $order->total);
        $g = $order->items()->where('is_gift', true)->sole();
        $this->assertEquals(0, $g->line_total);
        $this->assertEquals(4, $gift->fresh()->stock);
        $this->assertEquals(1000, Offer::where('type', Offer::BOGO)->value('discount_given'));
    }

    public function test_pos_channel_and_admin_page(): void
    {
        Modules::save(['offers' => true, 'store_sales' => true, 'pos' => true]);
        $p = $this->product(1000);
        $web = Offer::create(['name' => 'Online only', 'type' => Offer::FLASH, 'is_active' => true, 'product_id' => $p->id, 'percent' => 10, 'channels' => ['web']]);

        $sell = fn () => app(StoreSales::class)->create(['phone' => '01811000222', 'name' => 'Rahim', 'warehouse_id' => app(StockService::class)->defaultWarehouse()->id,
            'items' => [['product_id' => $p->id, 'qty' => 1]], 'sale_type' => 'cash', 'payments' => []], $this->mgr)->fresh();
        $this->assertEquals(1000, $sell()->subtotal);

        $web->update(['channels' => ['web', 'pos']]);
        $o = $sell();
        $this->assertEquals(900, $o->subtotal);
        $this->assertSame($web->id, $o->items()->value('offer_id'));

        Livewire::actingAs($this->mgr, 'web')->test(ManageOffers::class)->assertSuccessful()->assertCanSeeTableRecords([$web]);
        Modules::save(['offers' => false]);
        $this->actingAs($this->mgr, 'web')->get('/admin/marketing/offers')->assertForbidden();
    }
}
