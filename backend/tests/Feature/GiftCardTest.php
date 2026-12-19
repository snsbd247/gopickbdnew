<?php

namespace Tests\Feature;

use App\Filament\Resources\GiftCardResource;
use App\Filament\Resources\GiftCardResource\Pages\ListGiftCards;
use App\Models\Customer;
use App\Models\GiftCard;
use App\Models\User;
use App\Services\Accounting\ChartOfAccounts;
use App\Services\Accounting\Ledger;
use App\Services\GiftCard\GiftCards;
use App\Services\Wallet\WalletService;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Gift cards & vouchers (মডিউল gift_cards, মালিক 2026-12-20) */
class GiftCardTest extends TestCase
{
    use RefreshDatabase;

    private User $mgr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        app(ChartOfAccounts::class)->ensure();
        $this->mgr = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $this->mgr->assignRole(User::ROLE_MANAGER);
    }

    private function bal(string $k): float
    {
        return app(Ledger::class)->balance(app(ChartOfAccounts::class)->get($k));
    }

    private function on(): void
    {
        Modules::save(['gift_cards' => true, 'wallet' => true]);
    }

    public function test_module_needs_wallet_and_page_needs_the_module(): void
    {
        $this->assertSame('Gift cards & vouchers: Needs Wallet: the card amount goes to the customer\'s wallet.',
            Modules::validate(['gift_cards' => true, 'wallet' => false]));
        $this->actingAs($this->mgr)->get(GiftCardResource::getUrl())->assertForbidden();
        $this->on();
        $this->actingAs($this->mgr)->get(GiftCardResource::getUrl())->assertOk()->assertSee(['Gift cards &amp; vouchers', 'Make gift cards'], false);
        $this->assertContains('gift_cards', \App\Sync\Tables::ONLINE_ONLY);
    }

    public function test_sell_cards_print_and_customer_adds_one_to_wallet(): void
    {
        $this->on();
        Livewire::actingAs($this->mgr)->test(ListGiftCards::class)
            ->callAction('makeCards', ['amount' => 500, 'count' => 2, 'is_paid' => '1', 'payment_method' => 'bkash', 'payment_ref' => 'TRX9', 'recipient_name' => 'Mitu'])
            ->assertHasNoActionErrors();
        $cards = GiftCard::orderBy('id')->get();
        $this->assertCount(2, $cards);
        $this->assertMatchesRegularExpression('/^[2-9A-HJKMNP-Z]{12}$/', $cards[0]->code);
        $this->assertNotSame($cards[0]->code, $cards[1]->code);
        $this->assertSame(1000.0, $this->bal('bkash'));
        $this->assertSame(1000.0, $this->bal('gift_card_liability'));

        $this->actingAs($this->mgr)->get(route('admin.gift-cards.print', ['ids' => $cards->pluck('id')->implode(',')]))
            ->assertOk()->assertSee([$cards[0]->pretty(), $cards[1]->pretty(), '৳ 500', 'For Mitu']);
        Livewire::actingAs($this->mgr)->test(ListGiftCards::class)->set('search', substr($cards[1]->pretty(), 0, 9))
            ->assertCanSeeTableRecords([$cards[1]])->assertCanNotSeeTableRecords([$cards[0]]);

        // কাস্টমার নিজে (OTP-যাচাই করা অ্যাকাউন্ট): ছোট হাতে, ড্যাশসহ লিখলেও চলে
        $user = User::factory()->create(['phone' => '01711111111', 'phone_verified_at' => now()]);
        $c = Customer::create(['name' => 'Rina', 'phone' => '01711111111', 'user_id' => $user->id]);
        $this->actingAs($user)->getJson('/api/me/wallet')->assertOk()->assertJsonPath('data.gift_cards', true);
        $this->actingAs($user)->postJson('/api/me/wallet/gift-card', ['code' => strtolower($cards[0]->pretty())])
            ->assertOk()->assertJsonPath('added', 500)->assertJsonPath('data.balance', 500)->assertJsonPath('data.transactions.0.type', 'gift_card');
        $this->assertSame(GiftCard::REDEEMED, $cards[0]->fresh()->status);
        $this->assertSame($c->id, $cards[0]->fresh()->redeemed_customer_id);
        $this->assertSame(500.0, $this->bal('gift_card_liability'));
        $this->assertSame(500.0, $this->bal('wallet_liability'));

        $this->actingAs($user)->postJson('/api/me/wallet/gift-card', ['code' => $cards[0]->code])
            ->assertStatus(422)->assertJsonPath('errors.code.0', 'This gift card has already been used.');
        $this->actingAs($user)->postJson('/api/me/wallet/gift-card', ['code' => 'AAAA-BBBB-CCCC'])
            ->assertStatus(422)->assertJsonPath('errors.code.0', 'This gift card code is not valid.');
    }

    public function test_free_voucher_expiry_disable_and_shop_use(): void
    {
        $this->on();
        $svc = app(GiftCards::class);
        [$v] = $svc->issue(['amount' => 200, 'count' => 1, 'is_paid' => false], $this->mgr);
        [$old] = $svc->issue(['amount' => 300, 'count' => 1, 'is_paid' => false, 'expires_at' => now()->addDay()->toDateString()], $this->mgr);
        $this->assertSame(0.0, $this->bal('gift_card_liability')); // প্রোমো: দেওয়ার সময় হিসাব নেই

        // বন্ধ করলে কাজ করে না, চালু করলে আবার করে
        Livewire::actingAs($this->mgr)->test(ListGiftCards::class)->callTableAction('disable', $v);
        $this->assertSame(GiftCard::DISABLED, $v->fresh()->status);
        $c = Customer::create(['name' => 'Karim', 'phone' => '01811000222']);
        try {
            $svc->redeem($v->code, $c);
            $this->fail('Disabled card worked');
        } catch (\RuntimeException $e) {
            $this->assertSame('This gift card is not active.', $e->getMessage());
        }
        Livewire::actingAs($this->mgr)->test(ListGiftCards::class)->callTableAction('enable', $v->fresh());

        // কাউন্টারে: ফোন দিয়ে কাস্টমারের ওয়ালেটে (নতুন কাস্টমারও তৈরি হয়)
        Livewire::actingAs($this->mgr)->test(ListGiftCards::class)
            ->callAction('redeemCard', ['code' => $v->pretty(), 'phone' => '01911000555', 'name' => 'Nipa'])->assertHasNoActionErrors();
        $nipa = Customer::where('phone', '01911000555')->sole();
        $this->assertSame(200.0, app(WalletService::class)->balanceOf($nipa));
        $this->assertSame(200.0, $this->bal('cashback')); // ফ্রি ভাউচার = পুরস্কারের খরচ

        $this->travel(3)->days();
        try {
            $svc->redeem($old->code, $c);
            $this->fail('Expired card worked');
        } catch (\RuntimeException $e) {
            $this->assertSame('This gift card has expired.', $e->getMessage());
        }
        $this->assertSame('expired', $old->fresh()->state());
        $t = GiftCards::totals();
        $this->assertSame(0, $t['unused_count']);
        $this->assertSame(200.0, $t['used_month']);
    }
}
