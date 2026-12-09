<?php

namespace Tests\Feature;

use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Order\OrderService;
use App\Services\Sms\LogSmsSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        LogSmsSender::$sent = [];
        // SPA (stateful) রিকোয়েস্ট — session cookie লগইন
        $this->withHeaders(['Referer' => 'http://localhost', 'Origin' => 'http://localhost']);
    }

    private function lastOtp(): string
    {
        preg_match('/(\d{6})/', end(LogSmsSender::$sent)['message'], $m);

        return $m[1];
    }

    private function guestOrder(string $phone): Order
    {
        $zone = DeliveryZone::create(['name' => ['en' => 'Dhaka'], 'area_type' => 'inside_dhaka', 'charge' => 60, 'is_active' => true]);

        return app(OrderService::class)->place([
            'name' => 'Guest', 'phone' => $phone, 'address' => 'Road 1, Dhaka 1209',
            'delivery_zone_id' => $zone->id, 'items' => [['product_id' => Product::factory()->create()->id, 'qty' => 1]],
        ], Order::SOURCE_WEBSITE);
    }

    public function test_register_with_phone_otp_links_previous_guest_orders(): void
    {
        $old = $this->guestOrder('01712345678');

        $this->postJson('/api/auth/otp', ['phone' => '+8801712345678', 'purpose' => 'register'])->assertOk();
        $this->assertSame('01712345678', LogSmsSender::$sent[0]['phone']);

        $this->postJson('/api/auth/register', ['name' => 'Rina', 'phone' => '01712345678', 'otp' => '000000', 'password' => 'secret123'])
            ->assertUnprocessable()->assertJsonValidationErrors('otp');

        $this->postJson('/api/auth/register', ['name' => 'Rina', 'phone' => '01712345678', 'otp' => $this->lastOtp(), 'password' => 'secret123'])
            ->assertCreated()->assertJsonPath('user.phone_verified', true);

        $user = User::where('phone', '01712345678')->firstOrFail();
        $this->assertSame($user->id, $old->fresh()->user_id);
        $this->assertSame($user->id, $old->customer->fresh()->user_id);

        $this->getJson('/api/me/orders')->assertOk()->assertJsonPath('data.0.order_no', $old->order_no);
    }

    public function test_register_with_email_and_login_with_email_or_phone(): void
    {
        $this->postJson('/api/auth/register', ['name' => 'Mitu', 'email' => 'mitu@example.com', 'password' => 'secret123'])->assertCreated();
        $this->postJson('/api/auth/logout')->assertOk();

        $this->postJson('/api/auth/login', ['login' => 'MITU@example.com', 'password' => 'wrong-pass'])->assertUnprocessable();
        $this->postJson('/api/auth/login', ['login' => 'mitu@example.com', 'password' => 'secret123'])->assertOk()->assertJsonPath('user.email', 'mitu@example.com');

        User::factory()->create(['phone' => '01811111111', 'password' => 'pass12345']);
        $this->postJson('/api/auth/logout');
        $this->postJson('/api/auth/login', ['login' => '01811111111', 'password' => 'pass12345'])->assertOk();
    }

    public function test_register_requires_email_or_phone(): void
    {
        $this->postJson('/api/auth/register', ['name' => 'X', 'password' => 'secret123'])->assertUnprocessable();
    }

    public function test_email_account_does_not_get_unverified_phone_orders(): void
    {
        $old = $this->guestOrder('01999999999');
        $this->postJson('/api/auth/register', ['name' => 'Mitu', 'email' => 'm@example.com', 'password' => 'secret123'])->assertCreated();

        $this->assertNull($old->fresh()->user_id);
        $this->getJson('/api/me/orders')->assertJsonCount(0, 'data');
    }

    public function test_otp_login_and_attempt_limit(): void
    {
        User::factory()->create(['phone' => '01722222222']);

        $this->postJson('/api/auth/otp', ['phone' => '01722222222', 'purpose' => 'login'])->assertOk();
        $code = $this->lastOtp();

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/otp-login', ['phone' => '01722222222', 'otp' => '111111'])->assertUnprocessable();
        }
        // ৫ বার ভুলের পর সঠিক কোডও কাজ করবে না
        $this->postJson('/api/auth/otp-login', ['phone' => '01722222222', 'otp' => $code])->assertUnprocessable();
    }

    public function test_otp_sms_text_comes_from_admin_template(): void
    {
        // মাইগ্রেশন টেমপ্লেট বসায়; অ্যাডমিন {site} বাদ দিলে সেই লেখাই যায়
        \App\Models\MessageTemplate::where(['key' => 'otp', 'locale' => 'en'])->update(['body' => 'Your login code {code}, valid {minutes} min.']);
        $this->postJson('/api/auth/otp', ['phone' => '01744444444', 'purpose' => 'login'])->assertOk();
        $this->assertMatchesRegularExpression('/^Your login code \d{6}, valid 5 min\.$/', end(LogSmsSender::$sent)['message']);

        // কোড ছাড়া লেখা হলে ডিফল্টে ফেরে
        \App\Models\MessageTemplate::where(['key' => 'otp', 'locale' => 'en'])->update(['body' => 'Hello']);
        $this->postJson('/api/auth/otp', ['phone' => '01744444445', 'purpose' => 'login'])->assertOk();
        $this->assertStringContainsString('verification code', end(LogSmsSender::$sent)['message']);
    }

    public function test_otp_login_creates_account_for_new_number_and_links_guest_orders(): void
    {
        // রিসেট: অ্যাকাউন্ট নেই — SMS যায় না, উত্তর একই
        $this->postJson('/api/auth/otp', ['phone' => '01733333333', 'purpose' => 'reset'])->assertOk()->assertJsonPath('sent', true);
        $this->assertCount(0, LogSmsSender::$sent);

        // স্টাফের নম্বর: SMS নয়, লগইনও নয়
        User::factory()->create(['phone' => '01755555555', 'type' => 'admin']);
        $this->postJson('/api/auth/otp', ['phone' => '01755555555', 'purpose' => 'login'])->assertOk();
        $this->assertCount(0, LogSmsSender::$sent);

        // লগইন: নতুন নম্বরেও কোড যায়, মিললে অ্যাকাউন্ট তৈরি হয়
        $this->postJson('/api/auth/otp', ['phone' => '01733333333', 'purpose' => 'login'])->assertOk();
        $this->assertCount(1, LogSmsSender::$sent);
        $this->postJson('/api/auth/otp-login', ['phone' => '01733333333', 'otp' => $this->lastOtp()])->assertOk();
        $u = User::where('phone', '01733333333')->first();
        $this->assertSame(User::TYPE_CUSTOMER, $u->type);
        $this->assertNotNull($u->phone_verified_at);
    }

    public function test_otp_codes_are_hashed_and_rate_limited_per_number(): void
    {
        User::factory()->create(['phone' => '01744444444']);
        $this->postJson('/api/auth/otp', ['phone' => '01744444444', 'purpose' => 'reset'])->assertOk();

        $this->assertStringNotContainsString($this->lastOtp(), (string) DB::table('otp_codes')->value('code_hash'));

        DB::table('otp_codes')->insert(array_fill(0, 5, ['phone' => '01744444444', 'purpose' => 'reset', 'code_hash' => 'x', 'expires_at' => now()->addMinute(), 'created_at' => now()]));
        $this->postJson('/api/auth/otp', ['phone' => '01744444444', 'purpose' => 'reset'])->assertUnprocessable();
    }

    public function test_reset_password_with_otp(): void
    {
        User::factory()->create(['phone' => '01755555555', 'password' => 'oldpass123']);
        $this->postJson('/api/auth/otp', ['phone' => '01755555555', 'purpose' => 'reset']);

        $this->postJson('/api/auth/password/otp-reset', ['phone' => '01755555555', 'otp' => $this->lastOtp(), 'password' => 'newpass123'])->assertOk();
        $this->postJson('/api/auth/login', ['login' => '01755555555', 'password' => 'newpass123'])->assertOk();
    }

    public function test_account_endpoints_require_login_and_only_show_own_orders(): void
    {
        $this->getJson('/api/me')->assertUnauthorized();

        $other = $this->guestOrder('01766666666');
        $me = User::factory()->create(['phone' => '01777777777']);

        $this->actingAs($me, 'sanctum')->getJson('/api/me/orders/'.$other->order_no)->assertNotFound();
        $this->actingAs($me, 'sanctum')->getJson('/api/me')->assertOk()->assertJsonPath('user.id', $me->id);
    }

    public function test_addresses_and_wishlist(): void
    {
        $me = User::factory()->create();
        $p = Product::factory()->create();
        $this->actingAs($me, 'sanctum');

        $a = $this->postJson('/api/me/addresses', ['name' => 'Home', 'phone' => '01788888888', 'address' => 'House 5, Road 3, Mirpur'])->assertCreated();
        $this->assertTrue($a->json('data.is_default'));
        $this->postJson('/api/me/addresses', ['name' => 'Office', 'phone' => 'bad', 'address' => 'Somewhere long'])->assertUnprocessable();

        $other = User::factory()->create()->addresses()->create(['name' => 'X', 'phone' => '01700000000', 'address' => 'not mine']);
        $this->deleteJson('/api/me/addresses/'.$other->id)->assertNotFound();

        $this->postJson('/api/me/wishlist/sync', ['add' => [$p->id, 999999]])->assertOk()->assertJsonPath('ids', [$p->id]);
        $this->getJson('/api/me/wishlist')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson('/api/me/wishlist/sync', ['remove' => [$p->id]])->assertJsonPath('ids', []);
    }
}
