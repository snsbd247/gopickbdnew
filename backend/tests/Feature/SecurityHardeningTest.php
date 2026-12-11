<?php

namespace Tests\Feature;

use App\Filament\Resources\CustomerResource;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\Vendor;
use App\Services\Accounting\ChartOfAccounts;
use App\Services\Marketplace\VendorService;
use App\Services\Wallet\WalletService;
use App\Support\UploadGuard;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** নিরাপত্তা অডিট (2026-12-03) — যে ফাঁকগুলো বন্ধ করা হয়েছে সেগুলো আবার খুলে না যায় */
class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        app(ChartOfAccounts::class)->ensure();
        DeliveryZone::create(['name' => ['en' => 'Dhaka'], 'area_type' => 'inside_dhaka', 'charge' => 60, 'is_active' => true]);
    }

    private function checkout(User $as, string $phone, Product $p, array $extra = []): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($as)->postJson('/api/checkout', $extra + [
            'name' => 'Buyer', 'phone' => $phone, 'address' => 'House 1, Road 2, Dhanmondi', 'delivery_zone_id' => DeliveryZone::first()->id,
            'payment_method' => 'cod', 'use_wallet' => true, 'items' => [['product_id' => $p->id, 'qty' => 1]],
        ]);
    }

    public function test_someone_elses_phone_cannot_take_over_customer_or_wallet(): void
    {
        $victim = Customer::create(['name' => 'Victim', 'phone' => '01722222222']);
        app(WalletService::class)->adjust($victim, 500, 'Refund');
        $attacker = User::factory()->create(['email' => 'a@example.com', 'phone' => null]);
        $p = Product::factory()->create(['price' => 400, 'sale_price' => null, 'stock' => 5]);

        $no = $this->checkout($attacker, '01722222222', $p)->assertCreated()->json('order_no');
        $this->assertNull($victim->fresh()->user_id);
        $this->assertSame(500.0, app(WalletService::class)->balanceOf($victim));
        $this->assertSame(0.0, (float) Order::where('order_no', $no)->value('wallet_used'));
        $res = $this->getJson('/api/me/wallet')->assertOk();
        $this->assertEmpty($res->json('balance')); // ভিকটিমের ব্যালেন্স/লেনদেন দেখা যায় না
        $this->assertStringNotContainsString('Refund', $res->getContent());
    }

    public function test_storefront_login_is_for_customers_only(): void
    {
        $admin = User::factory()->create(['type' => User::TYPE_ADMIN, 'email' => 'boss@example.com', 'password' => 'secret123']);
        $admin->assignRole(User::ROLE_SUPER_ADMIN);
        $this->postJson('/api/auth/login', ['login' => 'boss@example.com', 'password' => 'secret123'])->assertStatus(422);
        $this->assertGuest('web');

        User::factory()->create(['email' => 'cust@example.com', 'password' => 'secret123']);
        $this->postJson('/api/auth/login', ['login' => 'cust@example.com', 'password' => 'secret123'])->assertOk();
    }

    public function test_account_lockout_after_repeated_wrong_passwords(): void
    {
        User::factory()->create(['email' => 'cust@example.com', 'password' => 'secret123']);
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/login', ['login' => 'cust@example.com', 'password' => 'wrong-'.$i])->assertStatus(422);
        }
        $this->postJson('/api/auth/login', ['login' => 'cust@example.com', 'password' => 'secret123'])->assertStatus(422);
    }

    public function test_deactivated_customer_session_stops_working(): void
    {
        $u = User::factory()->create();
        $this->actingAs($u)->getJson('/api/me')->assertOk();
        $u->forceFill(['is_active' => false])->save();
        $this->actingAs($u->fresh())->getJson('/api/me')->assertUnauthorized();
    }

    public function test_dangerous_uploads_are_detected(): void
    {
        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"></svg>');
        $disguised = UploadedFile::fake()->createWithContent('photo.png', '<html><script>alert(1)</script></html>');
        $this->assertTrue(UploadGuard::dangerous($svg));
        $this->assertTrue(UploadGuard::dangerous($disguised));
        $this->assertFalse(UploadGuard::dangerous(UploadedFile::fake()->image('photo.png', 20, 20)));

        // Canva/AI-র PNG: শুরুতেই লেখাভরা metadata (XMP) — আসল ছবি, তাই আটকাবে না (2026-12-12)
        $png = (string) UploadedFile::fake()->image('ad.png', 30, 30)->getContent();
        $text = "XML:com.adobe.xmp\0<x:xmpmeta><svg><html><script>caption</script></html></svg></x:xmpmeta>";
        $chunk = pack('N', strlen($text)).'tEXt'.$text.pack('N', crc32('tEXt'.$text));
        $withMeta = substr($png, 0, 33).$chunk.substr($png, 33); // signature(8) + IHDR(25)-এর পরে
        $this->assertNotFalse(getimagesizefromstring($withMeta));
        $this->assertFalse(UploadGuard::dangerous(UploadedFile::fake()->createWithContent('GoPick BD Ad.png', $withMeta)));
        // ছবির নাম দিয়ে SVG/HTML এখনো আটকায়
        $this->assertTrue(UploadGuard::dangerous(UploadedFile::fake()->createWithContent('x.png', '<svg onload="alert(1)"></svg>')));
    }

    public function test_order_staff_cannot_delete_customers_and_webhook_needs_secret(): void
    {
        $staff = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $staff->assignRole(User::ROLE_ORDER_STAFF);
        $this->actingAs($staff);
        $this->assertFalse(CustomerResource::canDelete(Customer::create(['name' => 'X', 'phone' => '01733333333'])));

        $this->postJson('/api/webhooks/whatsapp', ['entry' => []])->assertForbidden();
    }

    public function test_coupon_usage_limit_holds(): void
    {
        $c = Coupon::create(['code' => 'ONCE', 'type' => 'fixed', 'value' => 50, 'usage_limit' => 1, 'used_count' => 1, 'is_active' => true]);
        $p = Product::factory()->create(['price' => 400, 'sale_price' => null, 'stock' => 5]);
        $this->checkout(User::factory()->create(), '01744444444', $p, ['coupon' => 'ONCE'])->assertStatus(422);
        $this->assertSame(1, $c->fresh()->used_count);
    }

    public function test_vendor_and_employee_secrets_are_encrypted_at_rest(): void
    {
        $v = app(VendorService::class)->register(['shop_name' => 'Safe Shop', 'email' => 's@example.com', 'password' => 'secret123',
            'phone' => '01755555555', 'payout_method' => 'bkash', 'payout_account' => '01755555555']);
        $v->update(['nid' => '1234567890']);
        $raw = DB::table('vendors')->where('id', $v->id)->first();
        $this->assertNotSame('1234567890', $raw->nid);
        $this->assertNotSame('01755555555', $raw->payout_account);
        $this->assertSame('1234567890', Vendor::find($v->id)->nid);
    }
}
