<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\Customer;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Accounting\ChartOfAccounts;
use App\Services\Auth\OtpService;
use App\Services\Inventory\StockService;
use App\Services\Order\CheckoutException;
use App\Services\Order\OrderService;
use App\Services\Order\OrderStatusService;
use App\Services\Returns\ReturnService;
use App\Services\Settings\SettingsRepository;
use App\Services\Wallet\WalletService;
use App\Support\Branches;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

/** নিরাপত্তা/লজিক অডিট (2026-12-23): oversell, রিটার্ন, ওয়ালেটের মালিক, গেস্টের নাম বদল, কুপন, OTP, ট্র্যাকিং, Pathao */
class SecurityLogicFixesTest extends TestCase
{
    use RefreshDatabase;

    private DeliveryZone $zone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        app(ChartOfAccounts::class)->ensure();
        $this->zone = DeliveryZone::firstOrCreate(['area_type' => 'inside_dhaka'], ['name' => ['en' => 'Dhaka'], 'charge' => 60, 'is_active' => true]);
    }

    private function place(Product $p, string $phone, int $qty = 1, array $extra = [], array $meta = []): Order
    {
        return app(OrderService::class)->place(array_merge([
            'name' => 'Karim', 'phone' => $phone, 'address' => 'House 9, Road 2, Dhaka',
            'delivery_zone_id' => $this->zone->id, 'items' => [['product_id' => $p->id, 'qty' => $qty]],
        ], $extra), Order::SOURCE_WEBSITE, $meta);
    }

    private function deliver(Order $o): Order
    {
        foreach ([Order::CONFIRMED, Order::SHIPPED, Order::DELIVERED] as $to) {
            $o = app(OrderStatusService::class)->change($o, $to);
        }

        return $o;
    }

    // ---- ১. Multi-branch: গুদামে মাল না থাকলে ঋণাত্মক নয়, অর্ডার বাতিল ----

    public function test_multi_branch_checkout_never_sells_more_than_the_online_warehouse_has(): void
    {
        Modules::save(['branches' => true, 'inventory' => true]);
        Branches::flush();
        $online = Branches::onlineWarehouse();
        $s = app(StockService::class);
        $p = Product::factory()->create(['stock' => 0]);
        $s->adjust($p->id, null, $online->id, 2);

        $this->place($p, '01711000001', 2);
        $this->assertSame(0.0, $s->qtyIn($online->id, $p->id));

        // শেষ হয়ে গেলে পরের অর্ডার হয় না
        try {
            $this->place($p, '01711000002', 1);
            $this->fail('sold stock that is gone');
        } catch (CheckoutException $e) {
            $this->assertSame('items.0', $e->field);
        }

        // গুদাম-পর্যায়ে: মাঝখানে অন্য অর্ডার মাল নিয়ে গেলে (strict) ব্যতিক্রম, স্টক ঋণাত্মক নয়
        $s->adjust($p->id, null, $online->id, 1);
        $o = $this->place($p, '01711000003', 1);
        $o->items->first()->forceFill(['qty' => 3])->save();
        try {
            DB::transaction(fn () => $s->sellOrder($o->load('items'), strict: true));
            $this->fail('strict sale must stop');
        } catch (CheckoutException $e) {
            $this->assertSame('items', $e->field);
            $this->assertStringContainsString('out of stock', $e->getMessage());
        }
        $this->assertSame(0.0, $s->qtyIn($online->id, $p->id));
    }

    // ---- ২. রিটার্ন: একই লাইন দুবার + মোট ফেরতের সীমা ----

    public function test_duplicate_return_lines_cannot_exceed_bought_qty_and_refunds_are_capped(): void
    {
        $p = Product::factory()->create(['price' => 500, 'sale_price' => null, 'stock' => 10, 'cost_price' => 200]);
        $o = $this->deliver($this->place($p, '01711000010', 2));
        $item = $o->items->first();
        $rs = app(ReturnService::class);

        try {
            $rs->create($o, [['order_item_id' => $item->id, 'qty' => 2], ['order_item_id' => $item->id, 'qty' => 2]], 'quality');
            $this->fail('returned 4 of 2');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('cannot be returned', $e->getMessage());
        }
        $this->assertSame(0, \App\Models\ReturnRequest::count());

        // ১ + ১ = এক লাইনে ২
        $r = $rs->create($o, [['order_item_id' => $item->id, 'qty' => 1], ['order_item_id' => $item->id, 'qty' => 1]], 'quality');
        $this->assertCount(1, $r->items);
        $this->assertSame(2.0, (float) $r->items->first()->qty);
        $r->delete();

        // দুই রিটার্ন মিলিয়ে অর্ডারের মোটের বেশি ফেরত নয়
        $total = (float) $o->total;
        $wh = app(StockService::class)->defaultWarehouse()->id;
        $r1 = $rs->create($o, [['order_item_id' => $item->id, 'qty' => 1]], 'quality');
        $rs->receive($r1, $wh, []);
        $rs->complete($r1->fresh(), 'wallet', $total - 100);
        $r2 = $rs->create($o, [['order_item_id' => $item->id, 'qty' => 1]], 'quality');
        $rs->receive($r2, $wh, []);
        try {
            $rs->complete($r2->fresh(), 'wallet', 500);
            $this->fail('refunded more than the order total');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('already refunded', $e->getMessage());
        }
        $rs->complete($r2->fresh(), 'wallet', 100);
        $this->assertSame($total, (float) \App\Models\ReturnRequest::sum('refund_amount'));
    }

    // ---- ৩. ওয়ালেটের টাকা যে দিয়েছে, ফেরত/ক্যাশব্যাক তাকেই ----

    public function test_wallet_refund_and_cashback_go_to_the_buyer_who_paid(): void
    {
        $w = app(WalletService::class);
        $buyer = User::factory()->create(['phone' => '01711111111', 'phone_verified_at' => now()]);
        $payer = Customer::create(['name' => 'Rina', 'phone' => '01711111111', 'user_id' => $buyer->id]);
        $friendUser = User::factory()->create(['phone' => '01822222222', 'phone_verified_at' => now()]);
        $friend = Customer::create(['name' => 'Friend', 'phone' => '01822222222', 'user_id' => $friendUser->id]);
        $w->adjust($payer, 400, 'Gift');
        $p = Product::factory()->create(['price' => 1000, 'sale_price' => null, 'stock' => 5]);

        // অন্যের (বন্ধুর) ফোনে উপহার অর্ডার, ওয়ালেট ক্রেতার
        $order = fn () => $this->actingAs($buyer)->postJson('/api/checkout', [
            'name' => 'Friend', 'phone' => '01822222222', 'address' => 'House 1, Road 2, Dhanmondi', 'delivery_zone_id' => $this->zone->id,
            'payment_method' => 'cod', 'use_wallet' => true, 'items' => [['product_id' => $p->id, 'qty' => 1]],
        ])->assertCreated()->json('order_no');
        $o = Order::where('order_no', $order())->first();
        $this->assertSame([$friend->id, $payer->id, 400.0], [$o->customer_id, $o->wallet_customer_id, (float) $o->wallet_used]);
        $this->assertSame(0.0, $w->balanceOf($payer));

        app(OrderStatusService::class)->change($o, Order::CANCELLED);
        $this->assertSame(400.0, $w->balanceOf($payer));
        $this->assertSame(0.0, $w->balanceOf($friend));

        // ক্যাশব্যাক আর রিটার্নের ওয়ালেট-রিফান্ডও ক্রেতার
        app(SettingsRepository::class)->set('general.cashback_percent', '5');
        $o2 = $this->deliver(Order::where('order_no', $order())->first());
        $this->assertSame(50.0, $w->balanceOf($payer)); // 400 খরচ, 5% of 1000
        $this->assertSame(0.0, $w->balanceOf($friend));
        $rs = app(ReturnService::class);
        $r = $rs->create($o2, [['order_item_id' => $o2->items->first()->id, 'qty' => 1]], 'quality');
        $rs->receive($r, app(StockService::class)->defaultWarehouse()->id, []);
        $rs->complete($r->fresh(), 'wallet', 300);
        $this->assertSame(350.0, $w->balanceOf($payer));
        $this->assertSame(0.0, $w->balanceOf($friend));

        // পুরনো অর্ডার (wallet_customer_id নেই) আগের মতো অর্ডারের কাস্টমারকে
        $old = $this->place($p, '01822222222');
        $old->forceFill(['wallet_used' => 100, 'advance_paid' => 100])->save();
        $w->refundOrderUse($old->fresh());
        $this->assertSame(100.0, $w->balanceOf($friend));
    }

    // ---- ৪. গেস্ট অন্যের নম্বরে অর্ডার দিলে তার নাম/ইমেইল বদলায় না ----

    public function test_guest_checkout_does_not_overwrite_an_existing_customers_name_or_email(): void
    {
        $p = Product::factory()->create(['stock' => 10]);
        $c = Customer::create(['name' => 'Original Name', 'phone' => '01733000001', 'email' => 'owner@example.com']);

        $o = $this->place($p, '01733000001', 1, ['name' => 'Someone Else', 'email' => 'attacker@example.com']);
        $this->assertSame('Someone Else', $o->name); // অর্ডারে যা লেখা, সেটাই
        $this->assertSame(['Original Name', 'owner@example.com'], [$c->fresh()->name, $c->fresh()->email]);

        // নতুন কাস্টমার: লেখা নাম/ইমেইল বসে
        $this->place($p, '01733000002', 1, ['name' => 'New Person', 'email' => 'new@example.com']);
        $this->assertSame('New Person', Customer::where('phone', '01733000002')->value('name'));

        // নম্বরের মালিক (যাচাই করা ফোনের অ্যাকাউন্ট) নিজে বদলাতে পারে
        $u = User::factory()->create(['phone' => '01733000001', 'phone_verified_at' => now()]);
        $this->place($p, '01733000001', 1, ['name' => 'Updated Name'], ['user_id' => $u->id]);
        $this->assertSame('Updated Name', $c->fresh()->name);
    }

    // ---- ৫. জন-প্রতি কুপনের সীমা (চেকআউটের lock-সহ পথে) ----

    public function test_per_customer_coupon_limit_holds_on_the_locked_checkout_path(): void
    {
        $p = Product::factory()->create(['price' => 1000, 'sale_price' => null, 'stock' => 10]);
        Coupon::create(['code' => 'ONEEACH', 'type' => 'fixed', 'value' => 50, 'per_customer_limit' => 1, 'is_active' => true]);

        $this->assertSame(50.0, (float) $this->place($p, '01744000001', 1, ['coupon' => 'oneeach'])->discount);
        try {
            $this->place($p, '01744000001', 1, ['coupon' => 'ONEEACH']);
            $this->fail('coupon used twice by one customer');
        } catch (CheckoutException $e) {
            $this->assertSame('coupon', $e->field);
        }
        $this->assertSame(50.0, (float) $this->place($p, '01744000002', 1, ['coupon' => 'ONEEACH'])->discount);
        $this->assertSame(2, (int) Coupon::where('code', 'ONEEACH')->value('used_count'));
    }

    // ---- ৬. OTP একবারই ----

    public function test_otp_verifies_once_and_counts_wrong_tries(): void
    {
        $otp = app(OtpService::class);
        $id = DB::table('otp_codes')->insertGetId(['phone' => '01755000001', 'purpose' => 'login', 'code_hash' => Hash::make('123456'),
            'expires_at' => now()->addMinutes(5), 'created_at' => now()]);

        $this->assertFalse($otp->verify('01755000001', 'login', '000000'));
        $this->assertSame(1, (int) DB::table('otp_codes')->where('id', $id)->value('attempts'));
        $this->assertTrue($otp->verify('01755000001', 'login', '123456'));
        $this->assertFalse($otp->verify('01755000001', 'login', '123456'));
        $this->assertNotNull(DB::table('otp_codes')->where('id', $id)->value('used_at'));
    }

    // ---- ৭. ট্র্যাকিং: অর্ডার নম্বর + মোবাইল দুটোই ----

    public function test_tracking_needs_order_number_and_matching_phone(): void
    {
        $p = Product::factory()->create(['stock' => 10]);
        $a = $this->place($p, '01766000001');
        $this->place($p, '01766000001');

        // শুধু মোবাইলে (বা শুধু অর্ডার নম্বরে) অন্যের অর্ডার দেখা যায় না
        $this->postJson('/api/track', ['q' => '01766000001'])->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->postJson('/api/track', ['q' => $a->order_no])->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->postJson('/api/track', ['q' => '01766000001', 'phone' => '01766000001'])->assertUnprocessable()->assertJsonValidationErrors('q');
        $this->postJson('/api/track', ['q' => $a->order_no, 'phone' => '01799999999'])->assertUnprocessable()->assertJsonValidationErrors('q');

        $data = $this->postJson('/api/track', ['q' => strtolower($a->order_no), 'phone' => '+880 1766-000001'])->assertOk()->json('data');
        $this->assertCount(1, $data);
        $this->assertSame($a->order_no, $data[0]['order_no']);
        foreach (['name', 'phone', 'address', 'track_token'] as $k) {
            $this->assertArrayNotHasKey($k, $data[0]);
        }
    }

    // ---- ৮. Pathao: সেটিংসের integration secret কাউকে দেখানো হয় না ----

    public function test_pathao_integration_never_echoes_the_stored_secret_to_unsigned_callers(): void
    {
        $s = app(SettingsRepository::class);
        $s->set('courier.pathao.integration_secret', 'STORED-SECRET');
        $s->set('courier.pathao.webhook_secret', 'PSEC', encrypted: true);

        $res = $this->postJson('/api/webhooks/pathao', ['event' => 'webhook_integration'])->assertStatus(202);
        $this->assertFalse($res->headers->has('X-Pathao-Merchant-Webhook-Integration-Secret'));

        $this->postJson('/api/webhooks/pathao', ['event' => 'webhook_integration'], ['X-Pathao-Merchant-Webhook-Integration-Secret' => 'abc-123'])
            ->assertStatus(202)->assertHeader('X-Pathao-Merchant-Webhook-Integration-Secret', 'abc-123');
        $this->postJson('/api/webhooks/pathao', ['event' => 'webhook_integration'], ['X-PATHAO-Signature' => 'wrong'])
            ->assertStatus(202)->assertHeaderMissing('X-Pathao-Merchant-Webhook-Integration-Secret');
        $this->postJson('/api/webhooks/pathao', ['event' => 'webhook_integration'], ['X-PATHAO-Signature' => 'PSEC'])
            ->assertStatus(202)->assertHeader('X-Pathao-Merchant-Webhook-Integration-Secret', 'STORED-SECRET');
    }
}
