<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Accounting\ChartOfAccounts;
use App\Services\Accounting\Ledger;
use App\Services\Settings\SettingsRepository;
use App\Services\Wallet\WalletService;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** লয়্যালটি পয়েন্ট → ওয়ালেট (কাস্টমার নিজে) আর হোমপেজের সেকশন টগল */
class LoyaltyPointsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        app(ChartOfAccounts::class)->ensure();
        $this->withHeaders(['Referer' => 'http://localhost', 'Origin' => 'http://localhost']);
        $this->user = User::factory()->create(['phone' => '01711111111', 'phone_verified_at' => now()]);
        $this->customer = Customer::create(['name' => 'Rina', 'phone' => '01711111111', 'user_id' => $this->user->id, 'loyalty_points' => 469]);
    }

    private function rate(string $taka, string $min): void
    {
        $s = app(SettingsRepository::class);
        $s->set('general.points_taka_per_point', $taka);
        $s->set('general.points_min_convert', $min);
    }

    public function test_customer_converts_points_to_wallet_money(): void
    {
        $this->rate('0.5', '50');
        $this->actingAs($this->user)->getJson('/api/me/wallet')->assertOk()
            ->assertJsonPath('data.points', 469)->assertJsonPath('data.points_min', 50);

        $res = $this->actingAs($this->user)->postJson('/api/me/wallet/convert-points', ['points' => 400])->assertOk();
        $res->assertJsonPath('data.points', 69);
        $this->assertSame(200.0, (float) $res->json('data.balance'));
        $this->assertSame('points_conversion', $res->json('data.transactions.0.type'));
        $this->assertSame(69, $this->customer->fresh()->loyalty_points);
        $this->assertSame(200.0, app(WalletService::class)->balanceOf($this->customer));
        // হিসাবে: Cashback & rewards খরচ / ওয়ালেট দেনা
        $this->assertSame(200.0, app(Ledger::class)->balance(app(ChartOfAccounts::class)->get('cashback')));
    }

    public function test_limits_minimum_more_than_have_and_off(): void
    {
        $this->rate('1', '50');
        $this->actingAs($this->user)->postJson('/api/me/wallet/convert-points', ['points' => 49])->assertStatus(422);
        $this->actingAs($this->user)->postJson('/api/me/wallet/convert-points', ['points' => 470])->assertStatus(422);
        $this->rate('0', '50');
        $this->actingAs($this->user)->postJson('/api/me/wallet/convert-points', ['points' => 100])->assertStatus(422);
        $this->assertSame(469, $this->customer->fresh()->loyalty_points);
        $this->assertSame(0, WalletTransaction::count());
    }

    public function test_unverified_phone_or_guest_cannot_convert(): void
    {
        $this->rate('1', '1');
        $this->postJson('/api/me/wallet/convert-points', ['points' => 100])->assertUnauthorized();
        // OTP-যাচাই হয়নি এমন অ্যাকাউন্ট (কাস্টমার রেকর্ড নেই)
        $other = User::factory()->create(['phone' => '01799999999', 'phone_verified_at' => null]);
        $this->actingAs($other)->postJson('/api/me/wallet/convert-points', ['points' => 100])->assertForbidden();
        $this->assertSame(469, $this->customer->fresh()->loyalty_points);
    }

    public function test_homepage_sections_can_be_hidden_from_admin(): void
    {
        $this->getJson('/api/home')->assertOk()->assertJsonPath('show.categories', true)->assertJsonPath('show.popular', true);
        app(SettingsRepository::class)->set('homepage.show_popular_categories', '0');
        app(SettingsRepository::class)->set('homepage.show_popular_products', '0');
        $this->getJson('/api/home')->assertOk()->assertJsonPath('show.categories', false)->assertJsonPath('show.popular', false);
    }
}
