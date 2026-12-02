<?php

namespace Tests\Feature;

use App\Filament\Resources\WalletResource;
use App\Models\Customer;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Accounting\ChartOfAccounts;
use App\Services\Accounting\Ledger;
use App\Services\Inventory\StockService;
use App\Services\Order\OrderStatusService;
use App\Services\Returns\ReturnService;
use App\Services\Settings\SettingsRepository;
use App\Services\Wallet\WalletService;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** ফেজ ১৩ — Wallet */
class WalletTest extends TestCase
{
    use RefreshDatabase;

    private WalletService $w;
    private User $user;
    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        app(ChartOfAccounts::class)->ensure();
        $this->w = app(WalletService::class);
        // ওয়ালেট শুধু OTP-যাচাই করা ফোনের অ্যাকাউন্টে (নিরাপত্তা অডিট)
        $this->user = User::factory()->create(['phone' => '01711111111', 'phone_verified_at' => now()]);
        $this->customer = Customer::create(['name' => 'Rina', 'phone' => '01711111111', 'user_id' => $this->user->id]);
        DeliveryZone::create(['name' => ['en' => 'Dhaka'], 'area_type' => 'inside_dhaka', 'charge' => 60, 'is_active' => true]);
    }

    private function bal(string $k): float
    {
        return app(Ledger::class)->balance(app(ChartOfAccounts::class)->get($k));
    }

    private function checkout(Product $p, bool $useWallet = true): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->user)->postJson('/api/checkout', [
            'name' => 'Rina', 'phone' => '01711111111', 'address' => 'House 1, Road 2, Dhanmondi', 'delivery_zone_id' => DeliveryZone::first()->id,
            'payment_method' => 'cod', 'use_wallet' => $useWallet, 'items' => [['product_id' => $p->id, 'qty' => 1]],
        ]);
    }

    public function test_ledger_rules_balance_and_no_overdraft(): void
    {
        $this->w->adjust($this->customer, 300, 'Sorry for the delay');
        $this->assertSame(300.0, $this->w->balanceOf($this->customer));
        $this->assertSame(300.0, $this->bal('wallet_liability'));
        $this->assertSame(300.0, $this->bal('cashback'));

        try {
            $this->w->adjust($this->customer, -500, 'too much');
            $this->fail('overdraft');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Not enough', $e->getMessage());
        }
        $this->expectException(\RuntimeException::class);
        $this->w->adjust($this->customer, 50, ' '); // কারণ লাগবে
    }

    public function test_checkout_spends_wallet_and_cancel_gives_it_back(): void
    {
        $this->w->adjust($this->customer, 400, 'Gift');
        $p = Product::factory()->create(['price' => 1000, 'sale_price' => null, 'stock' => 5]);

        $res = $this->checkout($p)->assertCreated();
        $o = Order::where('order_no', $res->json('order_no'))->first();
        $this->assertSame([400.0, 400.0, 660.0, 'partial'], [(float) $o->wallet_used, (float) $o->advance_paid, (float) $o->cod_amount, $o->payment_status]);
        $this->assertSame(0.0, $this->w->balanceOf($this->customer));
        $this->assertSame(400.0, $this->bal('customer_advance'));

        app(OrderStatusService::class)->change($o, Order::CANCELLED);
        $this->assertSame(400.0, $this->w->balanceOf($this->customer));
        $this->assertSame(0.0, (float) $o->fresh()->advance_paid);
        $this->assertSame(0.0, $this->bal('customer_advance'));

        // ওয়ালেট না চাইলে খরচ হয় না; গেস্ট পারে না
        $res2 = $this->checkout($p, false)->assertCreated();
        $this->assertSame(0.0, (float) Order::where('order_no', $res2->json('order_no'))->value('wallet_used'));
    }

    public function test_cashback_on_delivery_and_taken_back_on_return(): void
    {
        app(SettingsRepository::class)->set('general.cashback_percent', '5');
        $p = Product::factory()->create(['price' => 1000, 'sale_price' => null, 'stock' => 5]);
        $o = Order::where('order_no', $this->checkout($p, false)->json('order_no'))->first();
        $s = app(OrderStatusService::class);
        foreach ([Order::CONFIRMED, Order::SHIPPED, Order::DELIVERED] as $to) {
            $o = $s->change($o, $to);
        }
        $this->assertSame(50.0, $this->w->balanceOf($this->customer));
        $s->change($o, Order::RETURNED);
        $this->assertSame(0.0, $this->w->balanceOf($this->customer));
        $this->assertSame(1, WalletTransaction::where('type', 'cashback_reversal')->count());
    }

    public function test_return_refund_to_wallet_and_account_api(): void
    {
        $p = Product::factory()->create(['price' => 800, 'sale_price' => null, 'stock' => 5, 'cost_price' => 400]);
        $o = Order::where('order_no', $this->checkout($p, false)->json('order_no'))->first();
        $s = app(OrderStatusService::class);
        foreach ([Order::CONFIRMED, Order::SHIPPED, Order::DELIVERED] as $to) {
            $o = $s->change($o, $to);
        }
        $rs = app(ReturnService::class);
        $r = $rs->create($o, [['order_item_id' => $o->items->first()->id, 'qty' => 1]], 'quality');
        $rs->receive($r, app(StockService::class)->defaultWarehouse()->id, []);
        $rs->complete($r->fresh(), 'wallet', 800);
        $this->assertSame(800.0, $this->w->balanceOf($this->customer));
        $this->assertSame(-800.0, $this->bal('sales_returns'));

        $api = $this->actingAs($this->user)->getJson('/api/me/wallet')->assertOk();
        $this->assertSame(800, $api->json('data.balance'));
        $this->assertSame('refund', $api->json('data.transactions.0.type'));
    }

    public function test_admin_wallet_page(): void
    {
        $this->w->adjust($this->customer, 100, 'Welcome');
        $admin = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $admin->assignRole(User::ROLE_SUPER_ADMIN);
        $this->actingAs($admin)->get(WalletResource::getUrl())->assertOk()->assertSee('Rina');
    }
}
