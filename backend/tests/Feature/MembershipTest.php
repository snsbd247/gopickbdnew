<?php

namespace Tests\Feature;

use App\Filament\Pages\Pos\PointOfSale;
use App\Filament\Resources\MemberResource\Pages\ManageMembers;
use App\Filament\Resources\MemberTierResource\Pages\ManageMemberTiers;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Member;
use App\Models\MemberTier;
use App\Models\Order;
use App\Models\PosTerminal;
use App\Models\Product;
use App\Models\User;
use App\Services\Inventory\StockService;
use App\Services\Membership\Membership;
use App\Services\Pos\PosService;
use App\Services\Settings\SettingsRepository;
use App\Services\Wallet\WalletService;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/** মেম্বারশিপ (মডিউল membership, plan.md §১৪.ঠ-১৩) */
class MembershipTest extends TestCase
{
    use RefreshDatabase;

    private User $mgr;

    private Membership $m;

    private Product $p;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Modules::save(['membership' => true, 'pos' => true, 'inventory' => true, 'store_sales' => true, 'wallet' => true, 'returns' => true]);
        $this->mgr = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $this->mgr->assignRole(User::ROLE_MANAGER);
        $this->actingAs($this->mgr, 'web');
        $this->m = app(Membership::class);
        MemberTier::create(['name' => 'Silver', 'min_spent' => 0, 'discount_percent' => 5]);
        MemberTier::create(['name' => 'Gold', 'min_spent' => 5000, 'discount_percent' => 10]);
        $this->p = Product::factory()->create(['name' => 'Shirt', 'price' => 1000, 'sale_price' => null, 'cost_price' => 600, 'stock' => 0]);
        app(StockService::class)->adjust($this->p->id, null, app(StockService::class)->defaultWarehouse()->id, 100);
    }

    private function shift(): \App\Models\PosSession
    {
        $pos = app(PosService::class);

        return $pos->currentSession($this->mgr) ?? $pos->openSession(PosTerminal::firstOrCreate(['name' => 'C1'], ['warehouse_id' => app(StockService::class)->defaultWarehouse()->id, 'is_active' => true]), $this->mgr, 0);
    }

    private function sell(string $phone, float $qty, array $more = [], ?float $pay = null): Order
    {
        $s = $this->shift();
        $q = app(PosService::class)->quote($s, [['product_id' => $this->p->id, 'qty' => $qty]], (float) ($more['discount'] ?? 0), $more['coupon'] ?? null, $phone, by: $this->mgr);

        return app(PosService::class)->checkout($s, $more + ['items' => [['product_id' => $this->p->id, 'qty' => $qty]], 'phone' => $phone, 'name' => 'Karim', 'payments' => [['method' => 'cash', 'amount' => $pay ?? $q['total']]]], $this->mgr);
    }

    public function test_join_discount_and_moving_up(): void
    {
        $c = $this->m->join(Customer::create(['name' => 'Karim', 'phone' => '01711111111']));
        $this->assertMatchesRegularExpression('/^M\d{8}$/', $c->member_no);
        $this->assertSame('Silver', $c->tier->name);
        $no = $c->member_no;
        $this->assertSame($no, $this->m->join($c)->member_no); // আবার করলে নম্বর একই

        $o = $this->sell('01711111111', 6); // 6000 − 5%
        $this->assertEquals([300, 300, 5700], [(float) $o->member_discount, (float) $o->discount, (float) $o->total]);
        $this->assertSame('Gold', $c->fresh()->tier->name); // এই বিক্রিতেই পরের ধাপ
        $this->assertEquals(900, (float) $this->sell('01711111111', 1)->total);

        // মেম্বার নয় → ছাড় নেই; মডিউল বন্ধ → ছাড় নেই
        $this->assertEquals(1000, (float) $this->sell('01722222222', 1)->total);
        Modules::save(['membership' => false]);
        $this->assertEquals(1000, (float) $this->sell('01711111111', 1)->total);
    }

    public function test_no_double_benefit(): void
    {
        $c = $this->m->join(Customer::create(['name' => 'Karim', 'phone' => '01711111111']));
        $c->forceFill(['user_id' => User::factory()->create(['phone' => '01711111111'])->id])->save();
        app(SettingsRepository::class)->set('wallet.cashback_percent', '2');
        Coupon::create(['code' => 'TEN', 'type' => 'percent', 'value' => 20, 'is_active' => true]);

        // কুপন → মেম্বারের ছাড় নয়
        $o = $this->sell('01711111111', 1, ['coupon' => 'TEN']);
        $this->assertEquals([0, 200], [(float) $o->member_discount, (float) $o->discount]);

        // মেম্বারের ছাড় পেলে সেই বিলে cashback নয়
        $before = app(WalletService::class)->balanceOf($c);
        $o = $this->sell('01711111111', 1);
        $this->assertEquals(50, (float) $o->member_discount);
        $this->assertEquals($before, app(WalletService::class)->balanceOf($c));

        // গ্রুপের দাম পেলে মেম্বারের ছাড় নয়
        $g = CustomerGroup::create(['name' => 'Staff', 'type' => 'percent', 'discount_percent' => 10]);
        $c->forceFill(['customer_group_id' => $g->id])->save();
        $q = app(PosService::class)->quote($this->shift(), [['product_id' => $this->p->id, 'qty' => 1]], 0, null, '01711111111', by: $this->mgr);
        if ($q['lines'][0]['group_price']) {
            $this->assertEquals(0, $q['member_discount']);
        }

        // ক্যাশিয়ারের ছাড়ের সীমায় মেম্বারের ছাড় গোনা হয় না, আর দুটো যোগ হয়
        $c->forceFill(['customer_group_id' => null])->save();
        $o = $this->sell('01711111111', 1, ['discount' => 20]);
        $this->assertEquals([50, 70, 930], [(float) $o->member_discount, (float) $o->discount, (float) $o->total]);
    }

    public function test_period_returns_and_fixed_tier(): void
    {
        $c = $this->m->join(Customer::create(['name' => 'Karim', 'phone' => '01711111111']));
        $o = $this->sell('01711111111', 6);
        $this->assertSame('Gold', $c->fresh()->tier->name);
        // এক বছরের বেশি পুরনো কেনা বাদ
        $o->forceFill(['created_at' => now()->subDays(400)])->save();
        $this->assertSame(1, $this->m->refreshAll());
        $this->assertSame('Silver', $c->fresh()->tier->name);
        app(SettingsRepository::class)->set(Membership::PERIOD, '0');
        $this->m->refreshAll();
        $this->assertSame('Gold', $c->fresh()->tier->name);
        // হাতে বসানো ধাপ থাকে
        $this->m->fix($c->fresh(), MemberTier::where('name', 'Silver')->value('id'));
        $this->m->refreshAll();
        $this->assertSame('Silver', $c->fresh()->tier->name);
        $this->m->fix($c->fresh(), null);
        $this->assertSame('Gold', $c->fresh()->tier->name);
        $this->artisan('membership:tiers')->assertSuccessful();

        $this->expectException(RuntimeException::class);
        $this->m->join(Customer::create(['name' => 'Walk-in', 'phone' => PosService::WALK_IN_PHONE]));
    }

    public function test_pages_card_and_scan(): void
    {
        Livewire::test(ManageMembers::class)->callAction('join', ['phone' => '01733333333', 'name' => 'Salma'])->assertHasNoActionErrors()->assertSee('Salma');
        $c = Customer::where('phone', '01733333333')->first();
        Customer::create(['name' => 'Big buyer', 'phone' => '01744444444', 'total_spent' => 20000]);
        Customer::create(['name' => 'Small buyer', 'phone' => '01755555555', 'total_spent' => 100]);
        Livewire::test(ManageMembers::class)->callAction('joinMany', ['min' => 10000])->assertHasNoActionErrors();
        $this->assertSame(2, Member::count());
        Livewire::test(ManageMembers::class)->callTableAction('changeTier', $c->id, ['tier' => MemberTier::where('name', 'Gold')->value('id')]);
        $this->assertTrue($c->fresh()->member_tier_fixed);
        Livewire::test(ManageMemberTiers::class)->assertSee('Silver')->callAction('period', ['days' => '90'])->callAction('create', ['name' => 'Platinum', 'min_spent' => 50000, 'discount_percent' => 15])->assertHasNoActionErrors();
        $this->assertSame(90, app(Membership::class)->periodDays());
        $this->get(route('admin.members.card', $c->id))->assertOk()->assertSee($c->member_no)->assertSee('<svg', false);

        // POS: কার্ড স্ক্যান → কাস্টমার আর ছাড়
        $this->shift();
        Livewire::test(PointOfSale::class)->call('scan', $c->member_no)->assertSet('phone', '01733333333')->assertSee('Gold')
            ->set('phone', '01755555555')->call('makeMember');
        $this->assertNotNull(Customer::where('phone', '01755555555')->value('member_no'));
        Livewire::test(ManageMembers::class)->callTableAction('leave', $c->id);
        $this->assertNull($c->fresh()->member_no);

        // অনুমতি ছাড়া নয়
        $rep = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $rep->assignRole(User::ROLE_CASHIER);
        $this->actingAs($rep, 'web');
        $this->get('/admin/members/tiers')->assertForbidden();
        $this->actingAs($this->mgr, 'web');
        Modules::save(['membership' => false]);
        $this->get('/admin/members')->assertForbidden();
    }
}
