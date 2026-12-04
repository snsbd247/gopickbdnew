<?php

namespace Tests\Feature;

use App\Filament\Pages\Account\MyProfile;
use App\Filament\Pages\GeneralSettings;
use App\Filament\Pages\Pos\PointOfSale;
use App\Filament\Pages\Reports;
use App\Filament\Pages\StockLevels;
use App\Filament\Resources\OrderResource;
use App\Filament\Resources\ProductResource;
use App\Filament\Resources\UserResource;
use App\Models\DeliveryZone;
use App\Models\PosTerminal;
use App\Models\Product;
use App\Models\User;
use App\Models\WarehouseStock;
use App\Services\Inventory\StockService;
use App\Services\Order\PriceCalculator;
use App\Services\Pos\PosService;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use App\Support\Qty;
use Database\Seeders\RolesSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** মুদি দোকান (plan.md §১৪.ঙ): ওজনে বিক্রি, Shareholder, কর্মচারীর রোল, সর্বনিম্ন অর্ডার আর ফ্রি ডেলিভারি */
class GroceryTest extends TestCase
{
    use RefreshDatabase;

    private PosTerminal $counter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Modules::save(['pos' => true, 'loose' => true]);
        $this->counter = PosTerminal::create(['name' => 'Counter 1', 'warehouse_id' => app(StockService::class)->defaultWarehouse()->id]);
    }

    private function user(string ...$roles): User
    {
        $u = User::factory()->create(['type' => User::TYPE_ADMIN, 'password' => 'oldpass123']);
        $u->assignRole($roles);

        return $u;
    }

    private function rice(array $attrs = []): Product
    {
        return Product::factory()->create(array_merge(['name' => ['en' => 'Miniket rice'], 'price' => 80, 'sale_price' => null, 'stock' => 10,
            'unit' => 'kg', 'sold_by_weight' => true], $attrs));
    }

    public function test_pos_sells_loose_item_by_weight_and_stock_goes_down_in_decimals(): void
    {
        $rice = $this->rice();
        $u = $this->user(User::ROLE_CASHIER);
        $this->actingAs($u);
        $s = app(PosService::class)->openSession($this->counter, $u, 0);

        // ওজনের পণ্যে চাপলে বক্স খোলে; ওজন দিলে কার্টে
        $screen = Livewire::test(PointOfSale::class)->call('add', $rice->id)
            ->assertSet('weighKey', $rice->id.'-0')->assertSee('enter the weight from the scale');
        $screen->set('weight', '0')->call('confirmWeight')->assertHasErrors('weight');
        $screen->set('weight', '1.25')->call('confirmWeight')->assertSet('weighKey', null)
            ->assertSet('cart.'.$rice->id.'-0.qty', 1.25)->assertSee('1.25');

        $order = app(PosService::class)->checkout($s, ['items' => [['product_id' => $rice->id, 'qty' => 1.25]],
            'payments' => [['method' => 'cash', 'amount' => 100]]], $u);
        $item = $order->items->first();
        $this->assertSame(1.25, $item->qty);
        $this->assertSame('kg', $item->unit);
        $this->assertSame('1.25 kg', $item->qtyLabel());
        $this->assertSame(100.0, (float) $item->line_total);
        $this->assertSame(8.75, $rice->fresh()->stock);
        $this->assertSame(8.75, (float) WarehouseStock::where('product_id', $rice->id)->sum('qty'));

        $this->get(route('admin.pos.receipt', $order))->assertOk()->assertSee('1.25 kg')->assertSee('Powered by Sync &amp; Solutions IT', false);
    }

    public function test_every_print_has_powered_by_footer(): void
    {
        $rice = $this->rice();
        $admin = $this->user(User::ROLE_SUPER_ADMIN);
        $this->actingAs($admin);
        $s = app(PosService::class)->openSession($this->counter, $admin, 0);
        $order = app(PosService::class)->checkout($s, ['items' => [['product_id' => $rice->id, 'qty' => 1]], 'payments' => [['method' => 'cash', 'amount' => 80]]], $admin);
        $text = 'Powered by Sync &amp; Solutions IT';

        $this->get(route('admin.invoices', ['ids' => $order->id]))->assertOk()->assertSee($text, false);
        $this->get(route('admin.pos.receipt', $order))->assertOk()->assertSee($text, false);
        $this->get(route('admin.pos.shift', $s))->assertOk()->assertSee($text, false);
        // অ্যাডমিনের যেকোনো পেজ (রিপোর্ট) প্রিন্টে প্রতি পাতার নিচে
        $this->get(Reports::getUrl())->assertOk()->assertSee('nr-powered-by', false)->assertSee($text, false);

        // অর্ডার নম্বরের শুরু সেটিং থেকে
        $this->assertStringStartsWith('ORD-', $order->order_no);
        app(\App\Services\Settings\SettingsRepository::class)->set(\App\Services\Order\OrderNumberGenerator::PREFIX, 'gs');
        $this->assertStringStartsWith('GS-', app(\App\Services\Order\OrderNumberGenerator::class)->next());

        config(['app.powered_by' => '']);
        $this->get(route('admin.pos.receipt', $order))->assertOk()->assertDontSee('Powered by', false);
    }

    public function test_pieces_stay_whole_and_loose_off_means_pieces(): void
    {
        $soap = Product::factory()->create(['price' => 40, 'stock' => 10]);
        $rice = $this->rice();
        $calc = app(PriceCalculator::class);

        $q = $calc->quote([['product_id' => $soap->id, 'qty' => 2.7], ['product_id' => $rice->id, 'qty' => 0.5]], null);
        $this->assertSame(2.0, $q['lines'][0]['qty']);
        $this->assertSame(0.5, $q['lines'][1]['qty']);
        $this->assertSame(120.0, $q['subtotal']);

        Modules::save(['loose' => false]);
        $q = $calc->quote([['product_id' => $rice->id, 'qty' => 2.5]], null);
        $this->assertSame(2.0, $q['lines'][0]['qty']);
        $this->assertFalse(Qty::validFor($rice, 2.5));
    }

    public function test_weight_label_barcode_adds_item_with_weight(): void
    {
        $rice = $this->rice(['scale_code' => '12']);
        $set = app(SettingsRepository::class);
        $pos = app(PosService::class);
        // বন্ধ থাকলে চেনে না
        $this->assertNull($pos->fromScaleLabel('2000120012505'));

        $set->set(PosService::SCALE_ON, '1');
        $set->set(PosService::SCALE_PREFIX, '2');
        $set->set(PosService::SCALE_CODE_LEN, '5');
        // 2 | 00012 | 001250 (গ্রাম) | চেক
        $this->assertSame([$rice->id, null, 1.25], $pos->fromScaleLabel('2000120012505'));
        $this->assertSame([$rice->id, null, 1.25], $pos->findByCode('2000120012505'));
        $this->assertNull($pos->fromScaleLabel('2000990012505'));

        // দামের লেবেল: 001000 পয়সা = ৳১০০ → ৳৮০/kg দরে 1.25 kg
        $set->set(PosService::SCALE_VALUE, 'price');
        $this->assertSame([$rice->id, null, 1.25], $pos->fromScaleLabel('2000120100005'));

        $set->set(PosService::SCALE_VALUE, 'weight');
        $u = $this->user(User::ROLE_CASHIER);
        $this->actingAs($u);
        $pos->openSession($this->counter, $u, 0);
        Livewire::test(PointOfSale::class)->call('scan', '2000120012505')
            ->assertSet('weighKey', null)->assertSet('cart.'.$rice->id.'-0.qty', 1.25);
    }

    public function test_website_minimum_step_min_order_and_free_delivery(): void
    {
        $rice = $this->rice(['qty_min' => 0.5, 'qty_step' => 0.5, 'stock' => 20]);
        $zone = DeliveryZone::create(['name' => ['en' => 'Nearby'], 'area_type' => 'inside_dhaka', 'charge' => 50, 'is_active' => true]);
        $set = app(SettingsRepository::class);
        $set->set(PriceCalculator::MIN_ORDER, '300');
        $set->set(PriceCalculator::FREE_OVER, '1000');
        $quote = fn (float $qty) => $this->postJson('/api/cart/quote', ['items' => [['product_id' => $rice->id, 'qty' => $qty]], 'delivery_zone_id' => $zone->id]);

        $this->assertSame('Minimum for Miniket rice is 0.5 kg.', $quote(0.3)->assertOk()->json('errors')['items.0'] ?? null);
        $this->assertSame('Miniket rice is sold in steps of 0.5 kg.', $quote(0.75)->assertOk()->json('errors')['items.0'] ?? null);
        $quote(1.5)->assertOk()->assertJsonPath('subtotal', 120)->assertJsonPath('min_order_short', 180)
            ->assertJsonPath('errors.min_order', 'Minimum order is ৳300. Add ৳180.00 more.')->assertJsonPath('delivery_charge', 50);
        $quote(5)->assertOk()->assertJsonPath('subtotal', 400)->assertJsonPath('errors', [])
            ->assertJsonPath('delivery_charge', 50)->assertJsonPath('free_delivery_short', 600);
        $quote(15)->assertOk()->assertJsonPath('subtotal', 1200)->assertJsonPath('delivery_charge', 0)->assertJsonPath('free_delivery_short', 0);

        // সর্বনিম্ন অর্ডার শুধু ওয়েবসাইটে, POS-এ নয়
        $u = $this->user(User::ROLE_CASHIER);
        $s = app(PosService::class)->openSession($this->counter, $u, 0);
        $this->assertSame([], app(PosService::class)->quote($s, [['product_id' => $rice->id, 'qty' => 0.3]])['errors']);
    }

    public function test_round_down_total_counts_paisa_as_discount(): void
    {
        $rice = $this->rice(['price' => 75]);
        $calc = app(PriceCalculator::class);
        $this->assertSame(93.75, $calc->quote([['product_id' => $rice->id, 'qty' => 1.25]], null)['total']);
        app(SettingsRepository::class)->set(PriceCalculator::ROUND_DOWN, '1');
        $q = $calc->quote([['product_id' => $rice->id, 'qty' => 1.25]], null);
        $this->assertSame(93.0, $q['total']);
        $this->assertSame(0.75, $q['discount']);
    }

    public function test_shareholder_sees_everything_but_changes_nothing(): void
    {
        $p = $this->rice();
        $sh = $this->user(User::ROLE_SHAREHOLDER);
        $this->actingAs($sh);

        foreach ([OrderResource::getUrl(), ProductResource::getUrl(), Reports::getUrl(), StockLevels::getUrl(), \App\Filament\Pages\Dashboard::getUrl()] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get(GeneralSettings::getUrl())->assertForbidden();
        $this->get(UserResource::getUrl())->assertForbidden();
        $this->get(ProductResource::getUrl('create'))->assertForbidden();
        $this->get(ProductResource::getUrl('edit', ['record' => $p]))->assertForbidden();
        $this->assertFalse(PointOfSale::canAccess());
        $this->assertFalse(ProductResource::canCreate());
        $this->assertFalse(ProductResource::canDelete($p));
        $this->assertTrue(ProductResource::canViewAny());

        // সার্ভারে শেষ পাহারা: কোনো রেকর্ড সেভ/মুছা যায় না
        try {
            $p->update(['price' => 1]);
            $this->fail('Shareholder could save a product');
        } catch (AuthorizationException) {
        }
        $this->assertSame('80.00', (string) $p->fresh()->price);
        try {
            $p->delete();
            $this->fail('Shareholder could delete a product');
        } catch (AuthorizationException) {
        }
        $this->assertNotNull($p->fresh());

        // নিজের প্রোফাইল বদলানো যায়
        Livewire::test(MyProfile::class)->set('data.name', 'Share Holder')->call('save')->assertHasNoErrors();
        $this->assertSame('Share Holder', $sh->fresh()->name);
    }

    public function test_cashier_only_sells_and_with_order_staff_also_handles_web_orders(): void
    {
        $cashier = $this->user(User::ROLE_CASHIER);
        $this->actingAs($cashier)->get(OrderResource::getUrl())->assertForbidden(); // রোলের পার্মিশনে Orders টিক নেই (v1.13.11)
        $this->get(PointOfSale::getUrl())->assertOk();

        $both = $this->user(User::ROLE_CASHIER, User::ROLE_ORDER_STAFF);
        $this->flushSession();
        $r = $this->actingAs($both)->get(OrderResource::getUrl());
        $this->assertSame(200, $r->status(), (string) $r->headers->get('Location'));
        $this->get(PointOfSale::getUrl())->assertOk();
        $this->get(GeneralSettings::getUrl())->assertForbidden();
    }
}
