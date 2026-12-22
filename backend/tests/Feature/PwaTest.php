<?php

namespace Tests\Feature;

use App\Filament\Pages\AppPush;
use App\Jobs\SendPush;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Models\PushCampaign;
use App\Models\PushSubscription;
use App\Models\User;
use App\Services\Order\OrderService;
use App\Services\Order\OrderStatusService;
use App\Services\Push\Push;
use App\Services\Push\WebPush;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

/** Customer app / PWA (মডিউল customer_app, v1.31.0 — মালিক 2026-12-20 "PWA আর Field sales একসাথে") */
class PwaTest extends TestCase
{
    use RefreshDatabase;

    private const FCM = 'https://fcm.googleapis.com/fcm/send/abc123:XYZ';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    private static function rawToDer(string $raw): string
    {
        $int = function (string $b): string {
            $b = ltrim($b, "\0");
            if ($b === '' || ord($b[0]) & 0x80) {
                $b = "\0".$b;
            }

            return "\x02".chr(strlen($b)).$b;
        };
        $body = $int(substr($raw, 0, 32)).$int(substr($raw, 32, 32));

        return "\x30".chr(strlen($body)).$body;
    }

    public function test_app_files_only_when_module_on_and_keys_sign_correctly(): void
    {
        $this->get('/manifest.webmanifest')->assertNotFound();
        $this->get('/sw.js')->assertNotFound();
        $this->getJson('/api/bootstrap')->assertJsonPath('app', null);
        $this->postJson('/api/push/subscribe', ['endpoint' => self::FCM])->assertNotFound();

        Modules::save(['customer_app' => true]);
        app(SettingsRepository::class)->set('general.site_name', 'Test Shop');
        $this->get('/manifest.webmanifest')->assertOk()
            ->assertJsonPath('name', 'Test Shop')->assertJsonPath('display', 'standalone')->assertJsonPath('scope', '/');
        $sw = $this->get('/sw.js')->assertOk()->assertHeader('Service-Worker-Allowed', '/');
        $this->assertStringContainsString("addEventListener('push'", $sw->getContent());
        $this->assertStringContainsString('"Test Shop"', $sw->getContent());
        $this->get('/offline')->assertOk()->assertSee('You are offline');
        $icon = $this->get('/pwa-icon-192.png')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertSame([192, 192], array_slice(getimagesizefromstring($icon->getContent()), 0, 2));
        $this->get('/pwa-icon-100.png')->assertNotFound();
        if (is_file(public_path('app/index.html'))) {
            $this->assertStringContainsString('rel="manifest"', $this->get('/')->getContent() ?: '');
        }

        // VAPID key: bootstrap-এ পাবলিক key (65 byte), প্রাইভেট encrypted সেটিং-এ — দ্বিতীয়বার একই key
        $key = $this->getJson('/api/bootstrap')->json('app.push_key');
        $this->assertSame(65, strlen(base64_decode(strtr($key, '-_', '+/'))));
        $this->assertSame($key, app(WebPush::class)->publicKey());

        // JWT: ES256 — পাবলিক key দিয়ে যাচাই হয়
        $jwt = app(WebPush::class)->jwt(self::FCM);
        [$h, $c, $sig] = explode('.', $jwt);
        $claims = json_decode(base64_decode(strtr($c, '-_', '+/')), true);
        $this->assertSame('https://fcm.googleapis.com', $claims['aud']);
        $raw = base64_decode(strtr($sig, '-_', '+/'));
        $this->assertSame(64, strlen($raw));
        $pub = openssl_pkey_get_details(openssl_pkey_get_private((string) app(SettingsRepository::class)->get(WebPush::PRIVATE_KEY)))['key'];
        $this->assertSame(1, openssl_verify($h.'.'.$c, self::rawToDer($raw), $pub, OPENSSL_ALGO_SHA256));
    }

    public function test_subscribe_order_push_inbox_and_expired(): void
    {
        Modules::save(['customer_app' => true]);
        Queue::fake([SendPush::class]);

        // অচেনা ঠিকানা (SSRF) বা http নয়
        $this->postJson('/api/push/subscribe', ['endpoint' => 'https://evil.example.com/x'])->assertStatus(422);
        $this->postJson('/api/push/subscribe', ['endpoint' => 'http://fcm.googleapis.com/x'])->assertStatus(422);

        $zone = DeliveryZone::create(['name' => ['en' => 'Dhaka'], 'area_type' => 'inside_dhaka', 'charge' => 60, 'is_active' => true]);
        $p = Product::factory()->create(['price' => 500, 'sale_price' => null, 'stock' => 10]);
        $o = app(OrderService::class)->place(['name' => 'Kamal', 'phone' => '01722000111', 'address' => 'House 4, Road 8, Banani, Dhaka',
            'delivery_zone_id' => $zone->id, 'items' => [['product_id' => $p->id, 'qty' => 1]]], Order::SOURCE_WEBSITE);
        $u = User::factory()->create(['type' => User::TYPE_CUSTOMER, 'phone' => '01722000111']);
        $o->customer->update(['user_id' => $u->id]);

        // লগইন করা কাস্টমার → অর্ডারের খবর পাবে; অতিথি → শুধু অফার
        $this->actingAs($u, 'sanctum')->postJson('/api/push/subscribe?lang=bn', ['endpoint' => self::FCM, 'keys' => ['p256dh' => 'p', 'auth' => 'a']])
            ->assertOk()->assertJsonPath('orders', true);
        $this->app['auth']->forgetGuards();
        $guestEp = 'https://updates.push.services.mozilla.com/wpush/v2/guest';
        $this->postJson('/api/push/subscribe', ['endpoint' => $guestEp])->assertOk()->assertJsonPath('orders', false);
        $mine = PushSubscription::where('endpoint_hash', Push::hash(self::FCM))->first();
        $this->assertSame($u->id, $mine->user_id);
        $this->assertSame('en', $mine->locale); // English only (v1.39.0)

        app(OrderStatusService::class)->change($o->fresh(), Order::CONFIRMED);
        Queue::assertPushed(SendPush::class, 1);
        $this->assertSame(1, $mine->messages()->count());

        // service worker: hash দিয়ে বার্তা আনে, একবারই
        $this->getJson('/api/push/inbox?h='.Push::hash(self::FCM))->assertOk()
            ->assertJsonPath('messages.0.title', 'অর্ডার কনফার্ম হয়েছে')
            ->assertJsonPath('messages.0.url', '/account/orders/'.$o->order_no);
        $this->getJson('/api/push/inbox?h='.Push::hash(self::FCM))->assertJsonCount(0, 'messages');
        $this->getJson('/api/push/inbox?h=nothex')->assertJsonCount(0, 'messages');

        // পাঠানো: 201 → ঠিক আছে; 410 → সাবস্ক্রিপশন মুছে যায়; অন্য ভুল ৫ বার → মুছে যায়
        Http::fake(['fcm.googleapis.com/*' => Http::response('', 201), 'updates.push.services.mozilla.com/*' => Http::response('', 410)]);
        (new SendPush($mine->id))->handle(app(WebPush::class));
        $this->assertNotNull($mine->fresh()->last_push_at);
        Http::assertSent(fn ($r) => str_starts_with($r->header('Authorization')[0] ?? '', 'vapid t=') && $r->header('TTL')[0] === '86400' && $r->body() === '');
        $guest = PushSubscription::where('endpoint_hash', Push::hash($guestEp))->first();
        (new SendPush($guest->id))->handle(app(WebPush::class));
        $this->assertNull($guest->fresh());

        // অনুমতি বাদ
        $this->postJson('/api/push/unsubscribe', ['endpoint' => self::FCM])->assertOk();
        $this->assertSame(0, PushSubscription::count());
    }

    public function test_admin_sends_offer_to_everyone(): void
    {
        Queue::fake([SendPush::class]);
        $mgr = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $mgr->assignRole(User::ROLE_MANAGER);
        $this->actingAs($mgr, 'web')->get(AppPush::getUrl())->assertForbidden();

        Modules::save(['customer_app' => true]);
        app(Push::class)->subscribe(self::FCM, null, null, null, 'en', null);
        app(Push::class)->subscribe('https://wns2-par02p.notify.windows.com/w/?token=x', null, null, null, 'en', null);
        $this->actingAs($mgr, 'web')->get(AppPush::getUrl())->assertOk()->assertSee('Notifications on');

        Livewire::actingAs($mgr, 'web')->test(AppPush::class)
            ->callAction('send', ['title' => 'Eid sale', 'body' => '20% off today', 'url' => 'https://evil.example.com'])
            ->assertHasActionErrors(['url']);
        Livewire::actingAs($mgr, 'web')->test(AppPush::class)
            ->callAction('send', ['title' => 'Eid sale', 'body' => '20% off today', 'url' => '/products'])
            ->assertHasNoActionErrors();
        $c = PushCampaign::first();
        $this->assertSame(2, $c->sent);
        Queue::assertPushed(SendPush::class, 2);

        $this->getJson('/api/push/inbox?h='.Push::hash(self::FCM))->assertJsonPath('messages.0.title', 'Eid sale');
        $this->assertSame(1, $c->fresh()->opened);
    }
}
