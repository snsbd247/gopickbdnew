<?php

namespace Tests\Feature;

use App\Filament\Resources\IncompleteOrderResource\Pages\ListIncompleteOrders;
use App\Filament\Resources\MessageTemplateResource;
use App\Jobs\SendCartSms;
use App\Models\DemoRecord;
use App\Models\IncompleteOrder;
use App\Models\LandingPage;
use App\Models\MessageTemplate;
use App\Models\NotificationLog;
use App\Models\Product;
use App\Models\User;
use App\Services\Settings\SettingsRepository;
use App\Services\Sms\SmsManager;
use Database\Seeders\MessageTemplateSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

/** v1.39.1: Abandoned carts — একজনকে বা বাছাই করা সবাইকে SMS (queue job, আসল SMS নয় — Http::fake) */
class AbandonedCartSmsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesSeeder::class, MessageTemplateSeeder::class]);
        $this->admin = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $this->admin->assignRole(User::ROLE_SUPER_ADMIN);
        $this->actingAs($this->admin);
    }

    private function cart(string $phone, string $status = IncompleteOrder::NEW, array $over = []): IncompleteOrder
    {
        $p = Product::factory()->create(['name' => ['en' => 'Fog Light Switch – Upper/Dipper'], 'slug' => 'fog-switch-'.$phone.'-'.uniqid()]);

        return IncompleteOrder::create($over + [
            'phone' => $phone, 'name' => 'Bikrom Guala', 'status' => $status, 'source' => 'website',
            'cart' => [['product_id' => $p->id, 'qty' => 2, 'name' => 'Fog Light Switch']],
        ]);
    }

    public function test_one_customer_gets_an_english_sms_through_the_gateway_and_becomes_contacted(): void
    {
        $cart = $this->cart('01328195498');
        $seen = $cart->updated_at->copy();
        $settings = app(SettingsRepository::class);
        $settings->set('sms.primary', 'greenweb');
        $settings->set('sms.greenweb.token', 'gw-token');
        Http::fake(['api.bdbulksms.net/*' => Http::response([['to' => '+8801328195498', 'status' => 'SENT', 'statusmsg' => 'SMS Sent Successfully']])]);
        $this->travel(5)->minutes();

        $expected = 'Dear Bikrom Guala, you did not finish your order for Fog Light Switch - Upper/Dipper. Order now: '.url('/p/'.$cart->cart[0]['product_id']);
        Livewire::test(ListIncompleteOrders::class)
            ->assertTableActionVisible('sms', $cart)
            ->mountTableAction('sms', $cart)
            ->assertSee($expected, false)
            ->assertSee('1 SMS')
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors()
            ->assertNotified('SMS queued for 1 customer');

        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'bdbulksms') && $r['to'] === '+8801328195498' && str_starts_with($r['message'], $expected));
        $log = NotificationLog::where('template_key', 'abandoned_cart')->sole();
        $this->assertSame(['sms', 'sent', 'greenweb', '01328195498'], [$log->channel, $log->status, $log->provider, $log->phone]);
        $this->assertNull($log->order_id);
        $this->get(\App\Filament\Resources\NotificationLogResource::getUrl())->assertOk()->assertSee('Abandoned cart reminder (sent by staff)');

        $cart->refresh();
        $this->assertSame(IncompleteOrder::CONTACTED, $cart->status);
        $this->assertSame($this->admin->id, $cart->contacted_by);
        $this->assertStringContainsString('SMS sent', (string) $cart->note);
        $this->assertTrue($cart->updated_at->equalTo($seen), '"Last seen" must not change');
    }

    public function test_selected_customers_get_one_sms_each_and_ordered_repeated_or_demo_are_skipped(): void
    {
        Queue::fake();
        $a = $this->cart('01711000001');
        $b = $this->cart('01711000002', IncompleteOrder::CONTACTED);
        $again = $this->cart('01711000001');
        $done = $this->cart('01711000003', IncompleteOrder::CONVERTED);
        $demo = $this->cart('01711000004');
        DemoRecord::tag($demo);

        Livewire::test(ListIncompleteOrders::class)
            ->assertSee('Bulk Action')->assertSee('Tick rows in the table first') // লেআউটে Filament-এর বাল্ক বাটন লুকানো, তাই নিজের মেনু
            ->assertTableActionHidden('sms', $done)
            ->assertTableBulkActionExists('sendSms')
            ->mountTableBulkAction('sendSms', [$a, $b, $again, $done, $demo])
            ->assertSee('2 customers will get one SMS each. Skipped: 1 already ordered, 1 repeated number, 1 demo.')
            ->setTableBulkActionData(['message' => 'Hi {name}, {product} is waiting: {link} -{site}'])
            ->callMountedTableBulkAction()
            ->assertHasNoTableBulkActionErrors()
            ->assertNotified('SMS queued for 2 customers');

        Queue::assertPushed(SendCartSms::class, 2);
        Queue::assertPushed(SendCartSms::class, fn (SendCartSms $j) => $j->cartId === $b->id
            && str_starts_with($j->message, 'Hi Bikrom Guala, Fog Light Switch - Upper/Dipper is waiting: '.url('/p/')));
        Queue::assertNotPushed(SendCartSms::class, fn (SendCartSms $j) => in_array($j->cartId, [$done->id, $demo->id], true));
    }

    public function test_job_never_texts_a_cart_that_ordered_meanwhile_or_demo(): void
    {
        $done = $this->cart('01711000005', IncompleteOrder::CONVERTED);
        $demo = $this->cart('01711000006');
        DemoRecord::tag($demo);

        Livewire::test(ListIncompleteOrders::class)->mountTableAction('sms', $demo)
            ->assertSee('Demo data — no SMS will be sent to this customer.')
            ->assertSee('Dear Bikrom Guala, you did not finish your order for Fog Light Switch - Upper/Dipper.', false); // প্রিভিউ তবু দেখায়

        (new SendCartSms($done->id, 'Hi'))->handle(app(SmsManager::class));
        (new SendCartSms($demo->id, 'Hi'))->handle(app(SmsManager::class));

        $this->assertSame(0, NotificationLog::count());
        $this->assertSame(IncompleteOrder::NEW, $demo->fresh()->status);
    }

    public function test_text_stays_english_with_short_links(): void
    {
        $bangla = IncompleteOrder::create(['phone' => '01889031318', 'name' => 'শাহ আলম', 'source' => 'website',
            'cart' => [['product_id' => 999999, 'qty' => 1, 'name' => 'বাইকের সুইচ'], ['product_id' => 999998, 'qty' => 1]]]);
        $v = $bangla->smsVars();
        $this->assertSame(['Customer', 'your items +1 more', url('/p/999999')], [$v['name'], $v['product'], $v['link']]);
        $text = MessageTemplate::render(MessageTemplate::abandonedCartText(), $v);
        $this->assertTrue(SmsManager::isPlain($text));
        $this->assertSame(1, SmsManager::parts($text));

        $p = Product::factory()->create(['slug' => 'rain-coat-set']);
        $lp = LandingPage::create(['product_id' => $p->id, 'title' => 'Rain coat', 'slug' => 'rain-coat', 'status' => LandingPage::PUBLISHED, 'sections' => []]);
        $landing = IncompleteOrder::create(['phone' => '01409204114', 'name' => 'Joy', 'source' => 'landing_page', 'landing_page_id' => $lp->id,
            'cart' => [['product_id' => $p->id, 'qty' => 1]]]);
        $this->assertSame(url('/l/'.$lp->id), $landing->smsVars()['link']);
        $this->get('/l/'.$lp->id)->assertRedirect('/lp/rain-coat');
        $this->get('/l/999999')->assertRedirect('/');

        $this->get('/p/'.$p->id)->assertRedirect('/product/rain-coat-set');
        $this->get('/p/999999')->assertRedirect('/');

        $this->assertSame(2, SmsManager::parts(str_repeat('a', 161)));
        $this->assertSame(3, SmsManager::parts(str_repeat('ক', 135)));
        $this->assertSame('Switch - Upper "Dipper" x 2', SmsManager::plain('Switch – Upper “Dipper” × 2'));
    }

    public function test_no_gateway_on_the_live_site_means_nothing_is_queued(): void
    {
        $sms = app(SmsManager::class);
        $this->assertTrue($sms->ready()); // লোকাল/টেস্টে লগে লেখে
        $this->app['env'] = 'production';
        try {
            $this->assertFalse($sms->ready());
            app(SettingsRepository::class)->set('sms.primary', 'greenweb');
            app(SettingsRepository::class)->set('sms.greenweb.token', 'gw-token');
            $this->assertTrue($sms->ready());
        } finally {
            $this->app['env'] = 'testing';
        }
    }

    /** মালিক 2026-12-24: কাকে SMS গেছে, কারটা যায়নি, কাকে পাঠানোই হয়নি — ফোন ধরে (ফিরে এলে নতুন কার্টেও) */
    public function test_sms_state_filter_card_and_pill_follow_the_phone(): void
    {
        $sent = $this->cart('01711000001');
        $failed = $this->cart('01711000002');
        $none = $this->cart('01711000003');
        $log = fn (string $phone, string $status, ?string $err = null) => NotificationLog::create([
            'phone' => $phone, 'channel' => 'sms', 'provider' => 'greenweb', 'template_key' => 'abandoned_cart', 'message' => 'x', 'status' => $status, 'error' => $err,
        ]);
        $log('01711000001', 'sent');
        $log('01711000002', 'failed', 'greenweb: You Don\'t Have Enough Balance !');
        $sent->update(['status' => IncompleteOrder::CONTACTED]);
        // একই কাস্টমার আবার চেকআউটে এসে নতুন কার্ট (New) — আগের SMS এখানেও দেখায়
        $again = $this->cart('01711000001');

        $ids = fn (string $state) => IncompleteOrder::smsState($state)->pluck('id')->sort()->values()->all();
        $this->assertSame([$sent->id, $again->id], $ids('sent'));
        $this->assertSame([$failed->id], $ids('failed'));
        $this->assertSame([$none->id], $ids('none'));

        $r = IncompleteOrder::withSmsInfo()->find($again->id);
        $this->assertSame(1, (int) $r->sms_sent);
        $this->assertStringContainsString('Balance', (string) IncompleteOrder::withSmsInfo()->find($failed->id)->sms_last_error);

        Livewire::test(ListIncompleteOrders::class)
            ->assertSee('Not messaged')->assertSee('Not sent yet')
            ->assertSee('✓ SMS')->assertSee('✕ SMS failed')
            ->call('nrSetCard', 'not_messaged')
            ->assertCanSeeTableRecords([$none])->assertCanNotSeeTableRecords([$failed, $again]);
    }

    public function test_failed_sms_warns_the_sender_once(): void
    {
        SendCartSms::warnFailed($this->admin->id, "greenweb: You Don't Have Enough Balance !");
        SendCartSms::warnFailed($this->admin->id, 'again');
        $this->assertSame(1, $this->admin->notifications()->count());
        $this->assertStringContainsString('no balance', json_encode($this->admin->notifications()->first()->data));
    }

    public function test_default_text_is_a_message_template_with_cart_variables(): void
    {
        $t = MessageTemplate::where(['key' => 'abandoned_cart', 'channel' => 'sms', 'locale' => 'en'])->sole();
        $this->assertSame(MessageTemplate::ABANDONED_CART_DEFAULT, $t->body);

        $this->get(MessageTemplateResource::getUrl('edit', ['record' => $t]))->assertOk()
            ->assertSee('Abandoned cart reminder (sent by staff)')->assertSee('{product}')->assertSee('{link}');

        $t->update(['body' => 'Hello {name}, order {product}: {link}']);
        $cart = $this->cart('01711000007');
        Livewire::test(ListIncompleteOrders::class)->mountTableAction('sms', $cart)
            ->assertTableActionDataSet(['message' => 'Hello {name}, order {product}: {link}']);
    }
}
