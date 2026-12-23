<?php

namespace Tests\Feature;

use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\OrderCancellation;
use App\Models\Product;
use App\Models\User;
use App\Services\Order\OrderService;
use App\Services\Order\OrderStatusService;
use App\Services\Sms\LogSmsSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** এক বক্সে ট্র্যাকিং + কাস্টমারের নিজে বাতিল (কনফার্মের আগে) + অ্যাডমিনের Cancellations */
class OrderCancellationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        LogSmsSender::$sent = [];
    }

    /** অর্ডারের নম্বরে OTP চেয়ে শেষ SMS-এর কোড */
    private function otp(string $orderNo, string $phone = '01711222333'): string
    {
        $this->postJson("/api/orders/{$orderNo}/cancel/otp", ['phone' => $phone])->assertOk()->assertJsonPath('phone_hint', '017•••••333');
        preg_match('/(\d{6})/', end(LogSmsSender::$sent)['message'], $m);

        return $m[1];
    }

    private function order(string $phone = '01711222333'): Order
    {
        $zone = DeliveryZone::firstOrCreate(['area_type' => 'inside_dhaka'], ['name' => ['en' => 'Dhaka'], 'charge' => 60, 'is_active' => true]);

        return app(OrderService::class)->place([
            'name' => 'Karim', 'phone' => $phone, 'address' => 'House 9, Road 2, Dhaka',
            'delivery_zone_id' => $zone->id, 'items' => [['product_id' => Product::factory()->create()->id, 'qty' => 1]],
        ], Order::SOURCE_WEBSITE);
    }

    public function test_search_by_order_no_and_phone_hides_personal_details(): void
    {
        $a = $this->order();
        $this->order(); // একই নম্বরে আরেকটা
        $this->order('01899000111');

        $one = $this->postJson('/api/track', ['q' => strtolower($a->order_no), 'phone' => '01711222333'])->assertOk()->json('data');
        $this->assertCount(1, $one);
        $this->assertSame($a->order_no, $one[0]['order_no']);
        $this->assertTrue($one[0]['can_cancel']);
        foreach (['name', 'phone', 'address', 'track_token'] as $k) {
            $this->assertArrayNotHasKey($k, $one[0]);
        }

        // শুধু মোবাইলে খোঁজা বন্ধ (নিরাপত্তা অডিট) — অন্যের নম্বর দিয়ে তার অর্ডার দেখা যেত
        $this->postJson('/api/track', ['q' => '+880 1711-222333'])->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->postJson('/api/track', ['q' => $a->order_no, 'phone' => '01700000000'])->assertUnprocessable()->assertJsonValidationErrors('q');

        // পেজ আছে, কিন্তু গুগলে নয়
        $this->get('/cancel-order')->assertOk()->assertSee('noindex, follow', false);

        // পুরনো দুই-ঘরের ট্র্যাকিং আগের মতোই পুরো তথ্য দেয়
        $this->postJson('/api/track', ['order_no' => $a->order_no, 'phone' => '01711222333'])->assertOk()->assertJsonPath('data.name', 'Karim');
    }

    public function test_guest_cancels_with_matching_phone_reason_and_otp(): void
    {
        $o = $this->order();

        // ভুল নম্বরে কোড যায় না
        $this->postJson("/api/orders/{$o->order_no}/cancel/otp", ['phone' => '01711222334'])->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->assertSame([], LogSmsSender::$sent);

        $this->postJson("/api/orders/{$o->order_no}/cancel", ['phone' => '01711222334', 'reason' => 'changed_mind', 'otp' => '123456'])
            ->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->postJson("/api/orders/{$o->order_no}/cancel", ['phone' => '01711222333', 'otp' => '123456'])->assertJsonValidationErrors('reason');
        $this->postJson("/api/orders/{$o->order_no}/cancel", ['phone' => '01711222333', 'reason' => 'other', 'otp' => '123456'])->assertJsonValidationErrors('note');
        // OTP ছাড়া বা ভুল OTP-তে বাতিল হয় না
        $this->postJson("/api/orders/{$o->order_no}/cancel", ['phone' => '01711222333', 'reason' => 'changed_mind'])->assertJsonValidationErrors('otp');
        $code = $this->otp($o->order_no);
        $this->assertSame('01711222333', end(LogSmsSender::$sent)['phone']);
        $this->postJson("/api/orders/{$o->order_no}/cancel", ['phone' => '01711222333', 'reason' => 'changed_mind', 'otp' => $code === '000000' ? '111111' : '000000'])
            ->assertJsonValidationErrors('otp');
        $this->assertSame(Order::PENDING, $o->fresh()->status);

        $this->postJson("/api/orders/{$o->order_no}/cancel", ['phone' => '01711222333', 'reason' => 'better_price', 'note' => 'Cheaper nearby', 'otp' => $code])
            ->assertOk()->assertJsonPath('data.status', Order::CANCELLED)->assertJsonPath('data.can_cancel', false);

        $o->refresh();
        $this->assertSame(Order::CANCELLED, $o->status);
        $this->assertTrue((bool) $o->stock_released);
        $this->assertSame('customer', $o->histories()->latest('id')->value('source'));
        $c = OrderCancellation::firstOrFail();
        $this->assertSame(['guest', 'better_price', 'Cheaper nearby', 'new'], [$c->channel, $c->reason, $c->note, $c->follow_up]);

        // দ্বিতীয়বার নয় — একই কোড আবার চলে না, নতুন কোডও যায় না
        $this->postJson("/api/orders/{$o->order_no}/cancel", ['phone' => '01711222333', 'reason' => 'changed_mind', 'otp' => $code])->assertJsonValidationErrors('reason');
        $this->postJson("/api/orders/{$o->order_no}/cancel/otp", ['phone' => '01711222333'])->assertJsonValidationErrors('reason');
        $this->assertSame(1, OrderCancellation::count());
    }

    public function test_confirmed_or_prepaid_orders_cannot_be_cancelled_online(): void
    {
        $confirmed = $this->order();
        app(OrderStatusService::class)->change($confirmed, Order::CONFIRMED);
        $this->postJson("/api/orders/{$confirmed->order_no}/cancel/otp", ['phone' => '01711222333'])
            ->assertJsonValidationErrors(['reason' => 'confirmed']);
        $this->postJson("/api/orders/{$confirmed->order_no}/cancel", ['phone' => '01711222333', 'reason' => 'changed_mind', 'otp' => '123456'])
            ->assertJsonValidationErrors(['reason' => 'confirmed']);
        $this->assertSame([], LogSmsSender::$sent);

        $paid = $this->order();
        $paid->forceFill(['advance_paid' => 100])->save();
        $this->postJson('/api/track', ['q' => $paid->order_no, 'phone' => '01711222333'])->assertJsonPath('data.0.can_cancel', false);
        $this->postJson("/api/orders/{$paid->order_no}/cancel/otp", ['phone' => '01711222333'])->assertJsonValidationErrors('reason');

        $this->assertSame(0, OrderCancellation::count());
    }

    public function test_customer_cancels_own_order_from_account_and_admin_sees_it(): void
    {
        $this->withHeaders(['Referer' => 'http://localhost', 'Origin' => 'http://localhost']);
        $user = User::factory()->create(['type' => User::TYPE_CUSTOMER, 'phone' => '01711222333']);
        $mine = $this->order();
        $mine->forceFill(['user_id' => $user->id])->save();
        $other = $this->order('01899000111');

        $this->actingAs($user)->getJson('/api/me/orders')->assertOk()->assertJsonPath('data.0.can_cancel', true);
        $this->actingAs($user)->postJson("/api/me/orders/{$other->order_no}/cancel/otp")->assertNotFound();
        $this->actingAs($user)->postJson("/api/me/orders/{$other->order_no}/cancel", ['reason' => 'changed_mind', 'otp' => '123456'])->assertNotFound();
        $this->actingAs($user)->postJson("/api/me/orders/{$mine->order_no}/cancel", ['reason' => 'ordered_by_mistake'])->assertJsonValidationErrors('otp');
        $this->actingAs($user)->postJson("/api/me/orders/{$mine->order_no}/cancel/otp")->assertOk()->assertJsonPath('phone_hint', '017•••••333');
        preg_match('/(\d{6})/', end(LogSmsSender::$sent)['message'], $m);
        $this->actingAs($user)->postJson("/api/me/orders/{$mine->order_no}/cancel", ['reason' => 'ordered_by_mistake', 'otp' => $m[1]])
            ->assertOk()->assertJsonPath('data.status', Order::CANCELLED);
        $this->assertSame('account', OrderCancellation::firstOrFail()->channel);
    }

    public function test_admin_sees_cancellations_gets_notified_and_logs_contact(): void
    {
        $admin = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $admin->assignRole(User::ROLE_SUPER_ADMIN);
        $o = $this->order();
        $this->postJson("/api/orders/{$o->order_no}/cancel", ['phone' => '01711222333', 'reason' => 'ordered_by_mistake', 'otp' => $this->otp($o->order_no)])->assertOk();

        $this->assertGreaterThan(0, $admin->notifications()->count());
        $this->assertNull(OrderCancellation::firstOrFail()->seen_at); // মেন্যুতে লাল ব্যাজ
        $this->actingAs($admin)->get('/admin/order-cancellations')->assertOk()->assertSee($o->order_no)->assertSee('Ordered by mistake');
        // পেজ খুললে ব্যাজ চলে যায়, কিন্তু ফলো-আপ এখনো New
        $this->assertNotNull(OrderCancellation::firstOrFail()->seen_at);
        $this->assertSame(0, OrderCancellation::whereNull('seen_at')->count());
        $this->assertSame('new', OrderCancellation::firstOrFail()->follow_up);

        $c = OrderCancellation::firstOrFail();
        \App\Filament\Resources\OrderCancellationResource::logContact($c, 'call', 'Will order next week', 'contacted');
        $c->refresh();
        $this->assertSame('contacted', $c->follow_up);
        $this->assertSame('call', $c->contacts[0]['method']);
        $this->assertNotNull($c->last_contacted_at);
    }
}
