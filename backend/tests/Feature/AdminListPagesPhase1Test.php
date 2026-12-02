<?php

namespace Tests\Feature;

use App\Filament\Resources\CategoryResource\Pages\ListCategories;
use App\Filament\Resources\CouponResource\Pages\ListCoupons;
use App\Filament\Resources\IncompleteOrderResource\Pages\ListIncompleteOrders;
use App\Filament\Resources\LandingPageResource\Pages\ListLandingPages;
use App\Filament\Resources\ShipmentResource\Pages\ListShipments;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\DeliveryZone;
use App\Models\IncompleteOrder;
use App\Models\LandingPage;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Order\OrderService;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** ধাপ ১: Categories, Landing Pages, Abandoned Carts, Shipments & COD, Coupons (UI.md §৩.চ) */
class AdminListPagesPhase1Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $u = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $u->assignRole(User::ROLE_SUPER_ADMIN);
        $this->actingAs($u);
    }

    private function order(string $phone = '01911000001'): Order
    {
        $zone = DeliveryZone::firstOrCreate(['area_type' => 'inside_dhaka'], ['name' => ['en' => 'Dhaka'], 'charge' => 60, 'is_active' => true]);

        return app(OrderService::class)->place([
            'name' => 'Rina', 'phone' => $phone, 'address' => 'House 4, Road 8, Banani, Dhaka', 'delivery_zone_id' => $zone->id,
            'items' => [['product_id' => Product::factory()->create(['price' => 1000])->id, 'qty' => 1]],
        ], Order::SOURCE_WEBSITE);
    }

    public function test_categories_page_cards_filters_and_safe_delete(): void
    {
        $main = Category::factory()->create(['name' => ['en' => 'Bed Sheets', 'bn' => 'বিছানার চাদর'], 'slug' => 'bed-sheets']);
        $sub = Category::factory()->create(['parent_id' => $main->id, 'slug' => 'cotton']);
        Product::factory()->create(['category_id' => $sub->id]);
        $empty = Category::factory()->create(['slug' => 'empty-one', 'is_active' => false]);

        Livewire::test(ListCategories::class)
            ->assertSee(['Categories', 'Organise products into main and sub-categories', 'Add Category', 'Total Categories', 'Sub-categories', 'Empty', 'Hidden', 'বিছানার চাদর'])
            ->call('nrSetCard', 'sub')->assertCanSeeTableRecords([$sub])->assertCanNotSeeTableRecords([$main, $empty]);
        Livewire::test(ListCategories::class)->set('f.status', 'hidden')->assertCanSeeTableRecords([$empty])->assertCanNotSeeTableRecords([$main]);
        Livewire::test(ListCategories::class)->set('f.parent', (string) $main->id)->assertCanSeeTableRecords([$main, $sub])->assertCanNotSeeTableRecords([$empty]);
        Livewire::test(ListCategories::class)->set('search', 'empty-one')->call('nrSearch')->assertCanSeeTableRecords([$empty])->assertCanNotSeeTableRecords([$main]);

        // প্রোডাক্ট/সাব-ক্যাটাগরি থাকলে মোছা যায় না; খালিটা যায়
        Livewire::test(ListCategories::class)->assertTableActionDisabled('delete', $sub)->assertTableActionDisabled('delete', $main)
            ->callTableAction('delete', $empty);
        $this->assertModelMissing($empty);
    }

    public function test_landing_pages_cards_and_actions(): void
    {
        $p = Product::factory()->create();
        $pub = LandingPage::create(['product_id' => $p->id, 'title' => 'Winter kantha', 'slug' => 'winter', 'locale' => 'bn', 'status' => LandingPage::PUBLISHED, 'sections' => []]);
        $draft = LandingPage::create(['product_id' => $p->id, 'title' => 'Draft one', 'slug' => 'draft-one', 'locale' => 'en', 'status' => LandingPage::DRAFT, 'sections' => []]);

        Livewire::test(ListLandingPages::class)
            ->assertSee(['Landing Pages', 'Create Landing Page', 'Published', 'Visits Today', 'Conversion (30d)', '/lp/winter', 'বাংলা'])
            ->call('nrSetCard', 'draft')->assertCanSeeTableRecords([$draft])->assertCanNotSeeTableRecords([$pub]);
        Livewire::test(ListLandingPages::class)->set('f.locale', 'bn')->assertCanSeeTableRecords([$pub])->assertCanNotSeeTableRecords([$draft]);

        Livewire::test(ListLandingPages::class)->callTableAction('duplicate', $pub);
        $this->assertSame(LandingPage::DRAFT, LandingPage::where('title', 'Winter kantha (copy)')->value('status'));
        Livewire::test(ListLandingPages::class)->callTableAction('delete', $draft);
        $this->assertSoftDeleted($draft);
    }

    public function test_abandoned_carts_cards_and_actions(): void
    {
        $new = IncompleteOrder::create(['phone' => '01711111111', 'name' => 'Rumana', 'cart' => [['product_id' => 1, 'qty' => 2, 'name' => 'Kantha']], 'source' => 'website', 'status' => IncompleteOrder::NEW]);
        $done = IncompleteOrder::create(['phone' => '01722222222', 'cart' => [], 'source' => 'landing_page', 'status' => IncompleteOrder::CONVERTED]);

        Livewire::test(ListIncompleteOrders::class)
            ->assertSee(['Abandoned Carts', 'Total Carts', 'Recovery Rate', '50%', 'Rumana', 'Kantha × 2'])
            ->call('nrSetCard', 'new')->assertCanSeeTableRecords([$new])->assertCanNotSeeTableRecords([$done]);
        Livewire::test(ListIncompleteOrders::class)->set('f.source', 'landing_page')->assertCanSeeTableRecords([$done])->assertCanNotSeeTableRecords([$new]);
        Livewire::test(ListIncompleteOrders::class)->mountTableAction('view', $new)->assertSee('Rumana');
        Livewire::test(ListIncompleteOrders::class)->callTableAction('contacted', $new, ['note' => 'will order tomorrow']);
        $this->assertSame(IncompleteOrder::CONTACTED, $new->fresh()->status);
        Livewire::test(ListIncompleteOrders::class)->callTableAction('delete', $done);
        $this->assertModelMissing($done);
    }

    public function test_shipments_cards_search_edit_and_cod(): void
    {
        $o = $this->order();
        $o->forceFill(['status' => Order::DELIVERED])->save();
        $s = Shipment::create(['order_id' => $o->id, 'courier' => 'pathao', 'tracking_code' => 'TRK777', 'cod_amount' => 1060, 'is_final' => true, 'sent_at' => now()]);
        $o2 = $this->order('01911000002');
        $s2 = Shipment::create(['order_id' => $o2->id, 'courier' => 'steadfast', 'tracking_code' => 'SF1', 'cod_amount' => 500, 'sent_at' => now()]);

        Livewire::test(ListShipments::class)
            ->assertSee(['Shipments &amp; COD', 'In Transit', 'COD Due', '৳ 1,060', 'TRK777'], false)
            ->call('nrSetCard', 'due')->assertCanSeeTableRecords([$s])->assertCanNotSeeTableRecords([$s2]);
        Livewire::test(ListShipments::class)->set('search', $o2->order_no)->call('nrSearch')->assertCanSeeTableRecords([$s2])->assertCanNotSeeTableRecords([$s]);
        Livewire::test(ListShipments::class)->set('f.courier', 'pathao')->assertCanSeeTableRecords([$s])->assertCanNotSeeTableRecords([$s2]);

        Livewire::test(ListShipments::class)->callTableAction('edit', $s2, ['tracking_code' => 'SF-NEW', 'delivery_fee' => 70]);
        $this->assertSame('SF-NEW', $s2->fresh()->tracking_code);
        Livewire::test(ListShipments::class)->callTableAction('settle', $s, ['settlement_ref' => 'INV-1']);
        $this->assertTrue($s->fresh()->cod_settled);
        Livewire::test(ListShipments::class)->call('nrSetCard', 'received')->assertCanSeeTableRecords([$s])->assertCanNotSeeTableRecords([$s2]);
    }

    public function test_coupons_cards_states_duplicate_delete(): void
    {
        $active = Coupon::create(['code' => 'EID10', 'type' => 'percent', 'value' => 10, 'is_active' => true]);
        $expired = Coupon::create(['code' => 'OLD', 'type' => 'fixed', 'value' => 100, 'is_active' => true, 'ends_at' => now()->subDay()]);
        $later = Coupon::create(['code' => 'SOON', 'type' => 'fixed', 'value' => 50, 'is_active' => true, 'starts_at' => now()->addDay()]);

        Livewire::test(ListCoupons::class)
            ->assertSee(['Coupons', 'Add Coupon', 'Scheduled', 'Expired', 'Discount Given', 'EID10', '10% off'])
            ->call('nrSetCard', 'active')->assertCanSeeTableRecords([$active])->assertCanNotSeeTableRecords([$expired, $later]);
        Livewire::test(ListCoupons::class)->set('f.state', 'expired')->assertCanSeeTableRecords([$expired])->assertCanNotSeeTableRecords([$active]);
        Livewire::test(ListCoupons::class)->set('f.type', 'percent')->assertCanSeeTableRecords([$active])->assertCanNotSeeTableRecords([$later]);

        Livewire::test(ListCoupons::class)->callTableAction('duplicate', $active, ['code' => 'EID20']);
        $this->assertSame(0, Coupon::where('code', 'EID20')->value('used_count'));
        Livewire::test(ListCoupons::class)->callTableAction('delete', $expired);
        $this->assertModelMissing($expired);
    }
}
