<?php

namespace Tests\Feature;

use App\Filament\Resources\OrderResource\Pages\ListOrders;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Order\OrderService;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Orders তালিকা — মালিকের স্যাম্পল (UI.md §৩.গ) */
class OrderListPageTest extends TestCase
{
    use RefreshDatabase;

    private DeliveryZone $zone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->zone = DeliveryZone::create(['name' => ['en' => 'Dhaka'], 'area_type' => 'inside_dhaka', 'charge' => 60, 'is_active' => true]);
        $u = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $u->assignRole(User::ROLE_SUPER_ADMIN);
        $this->actingAs($u);
    }

    private function order(string $source, string $phone, string $status = Order::PENDING, array $extra = []): Order
    {
        $o = app(OrderService::class)->place([
            'name' => 'তানিয়া আক্তার', 'phone' => $phone, 'address' => 'House 4, Road 8, Banani, Dhaka',
            'delivery_zone_id' => $this->zone->id, 'items' => [['product_id' => Product::factory()->create(['price' => 990])->id, 'qty' => 2]],
        ], $source);
        $o->forceFill(['status' => $status] + $extra)->save();

        return $o->fresh();
    }

    public function test_page_matches_sample_sections(): void
    {
        $this->order(Order::SOURCE_WEBSITE, '01911000001', Order::CONFIRMED);
        $this->order(Order::SOURCE_ADMIN, '01911000002', Order::CANCELLED);

        Livewire::test(ListOrders::class)
            ->assertSee(['Orders', 'Manage, track and process all customer orders', 'Create Order', 'Bulk Action', 'Export'])
            ->assertSee(['Total Orders', 'Pending', 'Confirmed', 'Processing', 'Shipped', 'Delivered', 'Cancelled'])
            ->assertSee(['All Orders (2)', 'Website (1)', 'Landing Page (0)', 'WhatsApp (0)', 'Facebook (0)', 'Phone (0)', 'Admin (1)'])
            ->assertSee(['All Dates', 'All Status', 'All Sources', 'All Payment', 'All Couriers', 'Search by Order ID, Phone, Name...', 'Filter'])
            ->assertSee(['Order ID', 'Customer', 'Source', 'Items', 'Amount', 'Payment', 'Courier', 'Order Status', 'Date &amp; Time'], false)
            ->assertSee(['তানিয়া আক্তার', '1 Item', '৳ 2,040', 'COD']);
    }

    public function test_same_phone_within_three_days_is_marked_possible_duplicate(): void
    {
        $first = $this->order(Order::SOURCE_WEBSITE, '01911000771', Order::CONFIRMED, ['created_at' => now()->subDay()]);
        $this->order(Order::SOURCE_WEBSITE, '01911000771', Order::CANCELLED, ['created_at' => now()->subHours(5)]);
        $dup = $this->order(Order::SOURCE_LANDING, '01911000771');
        // ৩ দিনের বাইরে = ডুপ্লিকেট নয়; একা অর্ডারও নয়
        $this->order(Order::SOURCE_WEBSITE, '01911000772', Order::PENDING, ['created_at' => now()->subDays(5)]);
        $late = $this->order(Order::SOURCE_WEBSITE, '01911000772');
        $alone = $this->order(Order::SOURCE_WEBSITE, '01911000773');

        $html = Livewire::test(ListOrders::class)->html();
        $this->assertSame(1, substr_count($html, '>Duplicate?</span>'));
        $this->assertStringContainsString('title="Same phone also ordered: #'.$first->order_no.'"', $html);

        // ফিল্টার: Possible duplicates
        Livewire::test(ListOrders::class)->set('status', 'duplicates')
            ->assertCanSeeTableRecords([$dup])->assertCanNotSeeTableRecords([$first, $late, $alone]);

        // অর্ডারের পাতা: সতর্কবার্তা + অন্য অর্ডারের লিংক (বাতিলটা নয়)
        $this->get(\App\Filament\Resources\OrderResource::getUrl('view', ['record' => $dup]))->assertOk()
            ->assertSee('Possible duplicate.')->assertSee('#'.$first->order_no)->assertSee('within 3 days');
        $this->get(\App\Filament\Resources\OrderResource::getUrl('view', ['record' => $first]))->assertOk()->assertDontSee('Possible duplicate.');
        $this->get(\App\Filament\Resources\OrderResource::getUrl('view', ['record' => $late]))->assertOk()->assertDontSee('Possible duplicate.');
    }

    public function test_products_column_is_a_shop_setting_off_by_default(): void
    {
        $one = $this->order(Order::SOURCE_WEBSITE, '01911000881');
        $one->items()->update(['product_name' => 'Motorcycle Fog Light Pass Switch / Upper-Dipper Switch <b>x</b>', 'qty' => 2]);
        $many = $this->order(Order::SOURCE_WEBSITE, '01911000882');
        $many->items()->update(['variant_label' => 'Red / XL']);
        foreach (['Helmet Lock', 'Rain Cover'] as $n) {
            $many->items()->create(['product_name' => $n, 'unit_price' => 100, 'qty' => 1, 'line_total' => 100, 'unit' => 'pcs']);
        }

        // বন্ধ (ডিফল্ট): আগের মতো Items
        Livewire::test(ListOrders::class)->assertSee('1 Item')->assertDontSee('Motorcycle Fog Light')->assertDontSee('2 more · 4 pcs');

        // Settings → General → Orders list চালু
        \Livewire\Livewire::test(\App\Filament\Pages\GeneralSettings::class)->assertSee('Orders list')
            ->set('data.site_name', 'Test Shop')->set('data.default_locale', 'en')->set('data.phone', '01700000000')
            ->set('data.order_list_products', true)->call('save')->assertHasNoErrors();
        $this->assertSame('1', app(\App\Services\Settings\SettingsRepository::class)->get(\App\Filament\Resources\OrderResource::LIST_PRODUCTS));

        Livewire::test(ListOrders::class)->assertSee('Products')
            ->assertSee('Motorcycle Fog Light Pass Switch / Upper-Dipper Switch &lt;b&gt;x&lt;/b&gt;', false)
            ->assertSee('<span class="q many">×2</span>', false)
            ->assertSee(['Red / XL', '2 more · 4 pcs total']) // Filament-এর HTML-এ + হয় &#43;
            ->assertDontSee('<b>x</b>', false);

        // আবার বন্ধ
        \Livewire\Livewire::test(\App\Filament\Pages\GeneralSettings::class)->assertSet('data.order_list_products', true)
            ->set('data.order_list_products', false)->call('save');
        Livewire::test(ListOrders::class)->assertDontSee('2 more · 4 pcs')->assertSee('Items');
    }

    public function test_eye_icon_opens_popup_and_order_details_goes_to_the_page(): void
    {
        $o = $this->order(Order::SOURCE_WEBSITE, '01911000777', Order::SHIPPED, ['customer_note' => 'বিকালে কল দিবেন', 'admin_note' => '<b>vip</b>']);
        Shipment::create(['order_id' => $o->id, 'courier' => 'steadfast', 'tracking_code' => 'TRK-778', 'cod_amount' => 0, 'sent_at' => now()]);
        $url = \App\Filament\Resources\OrderResource::getUrl('view', ['record' => $o]);

        $page = Livewire::test(ListOrders::class)->assertDontSee('House 4, Road 8, Banani, Dhaka')
            ->assertTableActionHasUrl('details', $url, $o);
        $this->assertSame($url, $page->instance()->getTable()->getRecordUrl($o));
        $page->mountTableAction('quickView', $o)->assertTableActionMounted('quickView')->assertNoRedirect()
            ->assertSee(['Order #'.$o->order_no, 'House 4, Road 8, Banani, Dhaka', 'TRK-778', 'বিকালে কল দিবেন', 'Grand Total', '৳ 2,040', 'Full details'])
            ->assertDontSee('<b>vip</b>', false);
    }

    public function test_on_hold_is_shown_and_first_page_has_50_orders(): void
    {
        foreach (range(1, 26) as $i) {
            $this->order(Order::SOURCE_WEBSITE, '019110001'.str_pad((string) $i, 2, '0', STR_PAD_LEFT));
        }
        Livewire::test(ListOrders::class)->assertDontSee('on hold</b>', false)->assertCountTableRecords(26)->assertSet('tableRecordsPerPage', 50); // v1.38.0: সব তালিকা ৫০টা করে
        $hold = $this->order(Order::SOURCE_WEBSITE, '01911000199', Order::ON_HOLD);
        Livewire::test(ListOrders::class)->assertSee('1 on hold</b>', false)
            ->call('setStatusFilter', Order::ON_HOLD)->assertCanSeeTableRecords([$hold])->assertCountTableRecords(1);
    }

    public function test_filter_bar_status_groups_source_payment_courier_date_and_search(): void
    {
        $pending = $this->order(Order::SOURCE_WEBSITE, '01911000011');
        $hold = $this->order(Order::SOURCE_FACEBOOK, '01911000012', Order::ON_HOLD);
        $confirmed = $this->order(Order::SOURCE_LANDING, '01911000013', Order::CONFIRMED, ['payment_method' => 'bkash', 'payment_status' => 'paid']);
        $shipped = $this->order(Order::SOURCE_PHONE, '01911000014', Order::SHIPPED);
        Shipment::create(['order_id' => $shipped->id, 'courier' => 'steadfast', 'cod_amount' => 0, 'sent_at' => now()]);
        $old = $this->order(Order::SOURCE_WEBSITE, '01911000015', Order::DELIVERED);
        $old->forceFill(['created_at' => now()->subDays(40)])->save();

        $page = fn () => Livewire::test(ListOrders::class);

        $page()->set('status', 'to_call')->assertCanSeeTableRecords([$pending, $hold])->assertCanNotSeeTableRecords([$confirmed, $shipped]);
        $page()->set('status', 'ready')->assertCanSeeTableRecords([$confirmed])->assertCanNotSeeTableRecords([$pending]);
        $page()->set('source', Order::SOURCE_PHONE)->assertCanSeeTableRecords([$shipped])->assertCanNotSeeTableRecords([$pending]);
        $page()->set('payment', 'bkash')->assertCanSeeTableRecords([$confirmed])->assertCanNotSeeTableRecords([$pending]);
        $page()->set('courier', 'steadfast')->assertCanSeeTableRecords([$shipped])->assertCanNotSeeTableRecords([$confirmed]);
        $page()->set('courier', 'none')->assertCanSeeTableRecords([$pending])->assertCanNotSeeTableRecords([$shipped]);
        $page()->set('date', '7d')->assertCanSeeTableRecords([$pending])->assertCanNotSeeTableRecords([$old]);
        $page()->set('search', '01911000013')->call('applyFilters')->assertCanSeeTableRecords([$confirmed])->assertCanNotSeeTableRecords([$pending]);
        $page()->set('search', '#'.$hold->order_no)->call('applyFilters')->assertCanSeeTableRecords([$hold])->assertCanNotSeeTableRecords([$pending]);
        $page()->call('setStatusFilter', Order::SHIPPED)->assertSet('status', Order::SHIPPED)->assertCanSeeTableRecords([$shipped])->assertCanNotSeeTableRecords([$pending]);

        // সোর্স ট্যাব
        $page()->set('activeTab', Order::SOURCE_FACEBOOK)->assertCanSeeTableRecords([$hold])->assertCanNotSeeTableRecords([$pending]);
    }

    public function test_bulk_status_change_and_filtered_export(): void
    {
        $a = $this->order(Order::SOURCE_WEBSITE, '01911000021');
        $b = $this->order(Order::SOURCE_WEBSITE, '01911000022');

        Livewire::test(ListOrders::class)
            ->callTableBulkAction('bulkStatus', [$a, $b], ['status' => Order::CONFIRMED])
            ->assertHasNoTableBulkActionErrors();
        $this->assertSame([Order::CONFIRMED, Order::CONFIRMED], [$a->fresh()->status, $b->fresh()->status]);

        Livewire::test(ListOrders::class)->set('status', Order::CONFIRMED)->callAction('exportCsv')->assertFileDownloaded();
    }

    public function test_pending_card_counts_new_orders_and_filters(): void
    {
        $this->order(Order::SOURCE_WEBSITE, '01911000011');
        $this->order(Order::SOURCE_WEBSITE, '01911000012');
        $this->order(Order::SOURCE_WEBSITE, '01911000013', Order::CONFIRMED);

        // মেনুর ব্যাজ আর ড্যাশবোর্ড = Pending কার্ড; On hold যোগ হয় না
        $this->order(Order::SOURCE_WEBSITE, '01911000014', Order::ON_HOLD);
        $badge = collect(filament()->getPanel('admin')->getNavigation())->flatMap(fn ($g) => $g->getItems())->first(fn ($i) => $i->getLabel() === 'Orders')->getBadge();
        $this->assertEquals(2, $badge);
        $todo = app(\App\Services\Report\DashboardData::class)->todo();
        $this->assertSame([2, 1], [$todo['pending'], $todo['on_hold']]);

        $page = Livewire::test(ListOrders::class);
        $this->assertSame(2, $page->instance()->statusCounts()['pending']);
        $page->call('setStatusFilter', Order::PENDING)
            ->assertSet('status', Order::PENDING)
            ->assertCountTableRecords(2);
    }
}
