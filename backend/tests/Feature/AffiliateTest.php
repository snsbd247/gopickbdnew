<?php

namespace Tests\Feature;

use App\Filament\Resources\AffiliatePayoutResource;
use App\Filament\Resources\AffiliatePayoutResource\Pages\ListAffiliatePayouts;
use App\Filament\Resources\AffiliateResource;
use App\Filament\Resources\AffiliateResource\Pages\ListAffiliates;
use App\Models\Affiliate;
use App\Models\AffiliatePayout;
use App\Models\AffiliateReferral;
use App\Models\Category;
use App\Models\Customer;
use App\Models\DeliveryZone;
use App\Models\JournalEntry;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Affiliate\Affiliates;
use App\Services\Order\OrderStatusService;
use App\Services\Settings\SettingsRepository;
use App\Services\Wallet\WalletService;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Affiliate / Reseller (মডিউল affiliate, plan.md §১৪.ট-১) */
class AffiliateTest extends TestCase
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

    private function payload(Product $p, int $qty, string $phone, array $extra = []): array
    {
        return ['name' => 'Buyer', 'phone' => $phone, 'address' => 'House 4, Road 2, Dhanmondi', 'delivery_zone_id' => $this->zone->id,
            'payment_method' => 'cod', 'items' => [['product_id' => $p->id, 'qty' => $qty]]] + $extra;
    }

    /** OTP-যাচাই করা কাস্টমার অ্যাকাউন্ট */
    private function member(string $phone): array
    {
        $u = User::factory()->create(['phone' => $phone, 'phone_verified_at' => now()]);
        $c = Customer::create(['name' => 'Sumi', 'phone' => $phone, 'user_id' => $u->id]);

        return [$u, $c];
    }

    public function test_apply_approve_order_from_link_delivery_release_and_payout(): void
    {
        [$u, $c] = $this->member('01711111111');
        $this->actingAs($u, 'sanctum')->getJson('/api/me/affiliate')->assertOk()->assertJsonPath('data.enabled', false);
        Modules::save(['affiliate' => true]);

        // আবেদন → Waiting → অ্যাডমিন Approve
        $this->actingAs($u, 'sanctum')->postJson('/api/me/affiliate', ['payout_method' => 'bkash', 'payout_account' => '01711111111'])
            ->assertOk()->assertJsonPath('data.status', 'pending');
        $this->actingAs($u, 'sanctum')->postJson('/api/me/affiliate', ['payout_method' => 'bkash', 'payout_account' => '01711111111'])->assertUnprocessable();
        $a = Affiliate::sole();
        Livewire::actingAs($this->mgr, 'web')->test(ListAffiliates::class)->assertCanSeeTableRecords([$a])
            ->callTableAction('approve', $a, ['rate' => null]);
        $this->assertSame(Affiliate::APPROVED, $a->fresh()->status);
        $code = $a->code;
        $this->actingAs($u, 'sanctum')->getJson('/api/me/affiliate')->assertJsonPath('data.code', $code)->assertJsonPath('data.rate', 5);

        // ক্লিক
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/aff/click', ['code' => strtolower($code)])->assertOk()->assertJsonPath('ok', true);
        $this->assertSame(1, $a->fresh()->clicks);

        // অতিথির অর্ডার লিংক থেকে: ক্যাটাগরি ১০%, অন্য পণ্য ডিফল্ট ৫%; ডেলিভারি চার্জে কমিশন নয়
        $cat = Category::create(['name' => ['en' => 'Sarees'], 'slug' => 'sarees', 'affiliate_rate' => 10]);
        $saree = Product::factory()->create(['price' => 1000, 'sale_price' => null, 'stock' => 20, 'category_id' => $cat->id]);
        $other = Product::factory()->create(['price' => 500, 'sale_price' => null, 'stock' => 20]);
        $body = $this->payload($saree, 2, '01811000222', ['ref' => $code, 'ref_at' => now()->subDay()->timestamp]);
        $body['items'][] = ['product_id' => $other->id, 'qty' => 1];
        $no = $this->postJson('/api/checkout', $body)->assertCreated()->json('order_no');
        $o = Order::where('order_no', $no)->sole();
        $this->assertSame($a->id, $o->affiliate_id);
        $r = AffiliateReferral::sole();
        $this->assertEquals(2500, $r->base_amount);
        $this->assertEquals(200 + 25, $r->amount); // 2000×10% + 500×5%
        $this->assertSame(AffiliateReferral::PENDING, $r->status);

        // নিজের নম্বরে নিজের লিংক = কমিশন নয়; মেয়াদ পার হওয়া লিংক = নয়
        $this->postJson('/api/checkout', $this->payload($other, 1, '01711111111', ['ref' => $code]))->assertCreated();
        $this->postJson('/api/checkout', $this->payload($other, 1, '01911000333', ['ref' => $code, 'ref_at' => now()->subDays(40)->timestamp]))->assertCreated();
        $this->assertSame(1, AffiliateReferral::count());

        // Delivered → earned; সময় পার → available + হিসাব
        $status = app(OrderStatusService::class);
        $status->change($o, Order::CONFIRMED, by: $this->mgr);
        $status->change($o->fresh(), Order::SHIPPED, by: $this->mgr);
        $status->change($o->fresh(), Order::DELIVERED, by: $this->mgr);
        $this->assertSame(AffiliateReferral::EARNED, $r->fresh()->status);
        $this->assertSame(0, app(Affiliates::class)->release()); // ৭ দিন হয়নি
        $this->travel(8)->days();
        $this->artisan('affiliate:release')->assertSuccessful();
        $this->assertSame(AffiliateReferral::AVAILABLE, $r->fresh()->status);
        $this->assertTrue(JournalEntry::where('source_event', 'affiliate.commission')->exists());

        // টাকা তোলা: সর্বনিম্নের কম → না; তারপর অনুরোধ → অ্যাডমিন দেন (bKash) → হিসাব
        $this->actingAs($u, 'sanctum')->postJson('/api/me/affiliate/payout', ['amount' => 100])->assertUnprocessable(); // min ৫০০
        app(SettingsRepository::class)->set(Affiliates::MIN_PAYOUT, '100');
        $this->actingAs($u, 'sanctum')->postJson('/api/me/affiliate/payout', ['amount' => 300])->assertUnprocessable(); // ব্যালান্সের বেশি
        $this->actingAs($u, 'sanctum')->postJson('/api/me/affiliate/payout', ['amount' => 200])->assertOk()
            ->assertJsonPath('data.stats.balance', 25)->assertJsonPath('data.stats.requested', 200);
        $p = AffiliatePayout::sole();
        Livewire::actingAs($this->mgr, 'web')->test(ListAffiliatePayouts::class)->assertCanSeeTableRecords([$p])
            ->callTableAction('pay', $p, ['method' => 'bkash', 'reference' => 'TRX123']);
        $this->assertSame(AffiliatePayout::PAID, $p->fresh()->status);
        $this->assertTrue(JournalEntry::where('source_event', 'affiliate.paid')->exists());

        // বাকি ৳২৫ Wallet-এ দেয়া
        Livewire::actingAs($this->mgr, 'web')->test(ListAffiliates::class)->callTableAction('pay', $a->getKey(), ['amount' => 25, 'method' => 'wallet']);
        $this->assertEquals(25, app(WalletService::class)->balanceOf($c));
        $this->actingAs($u, 'sanctum')->getJson('/api/me/affiliate')->assertJsonPath('data.stats.balance', 0)->assertJsonPath('data.stats.paid', 225);
    }

    public function test_cancelled_order_cancels_commission_and_landing_orders_count(): void
    {
        Modules::save(['affiliate' => true]);
        $a = app(Affiliates::class)->add('01755000111', 'Rina', 8, 'nagad', '01755000111', $this->mgr);
        $p = Product::factory()->create(['price' => 1000, 'sale_price' => null, 'stock' => 20]);
        $o = app(\App\Services\Order\OrderService::class)->place($this->payload($p, 1, '01866000777'), Order::SOURCE_WEBSITE, ['ref' => $a->code]);
        $r = AffiliateReferral::where('order_id', $o->id)->sole();
        $this->assertEquals(80, $r->amount); // নিজস্ব ৮%
        app(OrderStatusService::class)->change($o, Order::CANCELLED, by: $this->mgr);
        $this->assertSame(AffiliateReferral::CANCELLED, $r->fresh()->status);

        // স্টাফের ফোন অর্ডারে ref থাকলেও কমিশন নয়
        app(\App\Services\Order\OrderService::class)->place($this->payload($p, 1, '01866000888'), Order::SOURCE_PHONE, ['ref' => $a->code, 'created_by' => $this->mgr->id]);
        $this->assertSame(1, AffiliateReferral::count());

        // সাসপেন্ড করলে লিংক কাজ করে না
        Livewire::actingAs($this->mgr, 'web')->test(ListAffiliates::class)->callTableAction('stop', $a);
        $this->assertSame(Affiliate::SUSPENDED, $a->fresh()->status);
        app(\App\Services\Order\OrderService::class)->place($this->payload($p, 1, '01866000999'), Order::SOURCE_WEBSITE, ['ref' => $a->code]);
        $this->assertSame(1, AffiliateReferral::count());
    }

    public function test_pages_hidden_when_module_off_and_open_for_manager(): void
    {
        $this->actingAs($this->mgr, 'web')->get(AffiliateResource::getUrl())->assertForbidden();
        Modules::save(['affiliate' => true]);
        $this->actingAs($this->mgr, 'web')->get(AffiliateResource::getUrl())->assertOk()->assertSee(['Affiliates', 'Add affiliate', 'To pay']);
        $this->actingAs($this->mgr, 'web')->get(AffiliatePayoutResource::getUrl())->assertOk()->assertSee('Requests waiting');
        Livewire::actingAs($this->mgr, 'web')->test(ListAffiliates::class)
            ->callAction('addAffiliate', ['phone' => '01912000111', 'name' => 'Nila'])->assertHasNoActionErrors();
        $this->assertSame(Affiliate::APPROVED, Affiliate::sole()->status);
        $this->actingAs($this->mgr, 'web')->get(\App\Filament\Pages\GeneralSettings::getUrl())->assertOk()->assertSee('Approve new affiliates automatically');
    }
}
