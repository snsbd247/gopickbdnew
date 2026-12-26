<?php

namespace Tests\Feature;

use App\Filament\Pages\SocialInboxPage;
use App\Filament\Resources\OrderResource\Pages\CreateOrder;
use App\Jobs\ConnectSocialPage;
use App\Jobs\FetchSocialMedia;
use App\Jobs\FetchSocialProfile;
use App\Jobs\SendSocialMessage;
use App\Models\CannedReply;
use App\Models\Customer;
use App\Models\DeliveryZone;
use App\Models\Product;
use App\Models\SocialConversation as Conv;
use App\Models\SocialMessage as Msg;
use App\Models\User;
use App\Services\Settings\SettingsRepository;
use App\Services\Social\SocialInbox;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** Social inbox (মডিউল social_inbox, v1.48.0) — সব Meta কল Http::fake */
class SocialInboxTest extends TestCase
{
    use RefreshDatabase;

    private User $mgr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->mgr = User::factory()->create(['type' => User::TYPE_ADMIN, 'name' => 'Sumi']);
        $this->mgr->assignRole(User::ROLE_MANAGER);
        Modules::save(['social_inbox' => true]);
        app(SettingsRepository::class)->setMany(['social.page_id' => '111', 'social.instagram_id' => '222', 'social.page_token' => 'PAGE-TOKEN', 'social.app_secret' => 'sec', 'social.verify_token' => 'vt',
            'whatsapp.phone_number_id' => '333', 'whatsapp.access_token' => 'WA-TOKEN', 'whatsapp.app_secret' => 'wsec'], ['social.page_token', 'social.app_secret', 'social.verify_token', 'whatsapp.access_token', 'whatsapp.app_secret']);
        Http::preventStrayRequests();
        Storage::fake('local');
        Queue::fake([SendSocialMessage::class, FetchSocialProfile::class, FetchSocialMedia::class, ConnectSocialPage::class]);
    }

    private function hook(array $payload, string $url = '/api/webhooks/meta', string $secret = 'sec')
    {
        $body = json_encode($payload);

        return $this->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, $secret)], $body);
    }

    private function fb(array $message, string $from = 'PSID1', string $object = 'page', string $entry = '111', ?int $ms = null)
    {
        $echo = ! empty($message['is_echo']);

        return $this->hook(['object' => $object, 'entry' => [['id' => $entry, 'messaging' => [[
            'sender' => ['id' => $echo ? $entry : $from], 'recipient' => ['id' => $echo ? $from : $entry], 'timestamp' => $ms ?? now()->getTimestampMs(), 'message' => $message,
        ]]]]]);
    }

    private function wa(array $value)
    {
        return $this->hook(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['field' => 'messages', 'value' => $value + ['metadata' => ['phone_number_id' => '333']]]]]]], '/api/webhooks/whatsapp', 'wsec');
    }

    public function test_module_off_ignores_messages_and_hides_page(): void
    {
        Modules::save(['social_inbox' => false]);
        $this->fb(['mid' => 'm1', 'text' => 'Hi'])->assertOk(); // Meta যেন webhook বন্ধ না করে
        $this->assertSame(0, Conv::count());
        $this->actingAs($this->mgr)->get(SocialInboxPage::getUrl())->assertForbidden();
        foreach (['social_conversations', 'social_messages', 'canned_replies'] as $t) {
            $this->assertContains($t, \App\Sync\Tables::ONLINE_ONLY);
        }
    }

    public function test_webhook_verify_and_signature(): void
    {
        $this->get('/api/webhooks/meta?hub_mode=subscribe&hub_verify_token=vt&hub_challenge=12345')->assertOk()->assertSee('12345');
        $this->get('/api/webhooks/meta?hub_mode=subscribe&hub_verify_token=bad&hub_challenge=12345')->assertForbidden();
        $this->hook(['object' => 'page'], secret: 'wrong')->assertForbidden();
        app(SettingsRepository::class)->set('social.app_secret', null);
        $this->hook(['object' => 'page'], secret: '')->assertForbidden(); // secret না থাকলে কিছুই নয়
        $this->assertSame(0, Conv::count());
    }

    public function test_messenger_message_comes_in_once_and_finds_customer_by_phone(): void
    {
        $cust = Customer::create(['name' => 'Rina', 'phone' => '01711111111']);
        $this->fb(['mid' => 'm1', 'text' => 'দাম কত?'])->assertOk();
        $this->fb(['mid' => 'm1', 'text' => 'দাম কত?'])->assertOk(); // Meta আবার পাঠাল
        $this->fb(['mid' => 'm0', 'text' => 'Other page'], entry: '999')->assertOk(); // আমাদের Page নয়
        $c = Conv::sole();
        $this->assertSame(['messenger', 'PSID1', 1, null, 'দাম কত?'], [$c->channel, $c->contact_id, $c->unread, $c->phone, $c->last_message]);
        $this->assertSame(1, Msg::count());
        Queue::assertPushed(FetchSocialProfile::class, 1);
        $this->assertSame(1, $this->mgr->notifications()->count());

        $this->fb(['mid' => 'm2', 'text' => 'আমার নম্বর ০১৭১১-১১১১১১, ঠিকানা মিরপুর'])->assertOk();
        $c->refresh();
        $this->assertSame(['01711111111', $cust->id, 2, 'Rina'], [$c->phone, $c->customer_id, $c->unread, $c->name]);
        $this->assertSame(1, $this->mgr->notifications()->count(), 'না-পড়া থাকতে আবার বেল নয়');
        $this->assertNull(SocialInbox::phoneIn('order 2017111111119 id'));
    }

    public function test_page_inbox_replies_show_and_own_echo_is_not_doubled(): void
    {
        $this->fb(['mid' => 'm1', 'text' => 'Hi']);
        $c = Conv::sole();
        $this->fb(['mid' => 'e1', 'text' => 'Hello from the Page app', 'is_echo' => true]);
        $m = Msg::where('external_id', 'e1')->sole();
        $this->assertSame(['out', null, 0], [$m->direction, $m->user_id, $c->refresh()->unread]);

        app(SocialInbox::class)->reply($c, 'We have it', $this->mgr);
        $own = Msg::where('body', 'We have it')->sole();
        $own->update(['status' => 'sending']);
        $this->fb(['mid' => 'e2', 'text' => 'We have it', 'is_echo' => true]); // পাঠানোর উত্তরের আগেই echo
        $this->assertSame('e2', $own->refresh()->external_id);
        $this->assertSame(1, Msg::where('body', 'We have it')->count());

        $this->hook(['object' => 'page', 'entry' => [['id' => '111', 'messaging' => [['sender' => ['id' => 'PSID1'], 'recipient' => ['id' => '111'], 'timestamp' => now()->getTimestampMs(), 'read' => ['watermark' => now()->addSecond()->getTimestampMs()]]]]]]);
        $this->assertSame('read', $own->refresh()->status);
    }

    public function test_reply_is_sent_by_queue_and_window_rule(): void
    {
        $this->fb(['mid' => 'm1', 'text' => 'Hi']);
        $c = Conv::sole();
        Http::fake(['graph.facebook.com/*/111/messages' => Http::sequence()->push(['recipient_id' => 'PSID1', 'message_id' => 'out1'])->push(['error' => ['code' => 10, 'error_subcode' => 2534022, 'message' => 'outside']], 400)
            ->push(['recipient_id' => 'PSID1', 'message_id' => 'out3'])]);

        Livewire::actingAs($this->mgr)->test(SocialInboxPage::class)->call('open', $c->id)->set('reply', 'Yes, 500 Tk')->call('send')->assertSet('reply', '')->assertSee('Sending');
        $m = Msg::where('direction', 'out')->sole();
        Http::assertNothingSent();
        app()->call([new SendSocialMessage([$m->id]), 'handle']);
        app()->call([new SendSocialMessage([$m->id]), 'handle']); // দুবার চললেও একবারই যায়
        Http::assertSentCount(1);
        Http::assertSent(fn (HttpRequest $r) => $r->hasHeader('Authorization', 'Bearer PAGE-TOKEN') && ! str_contains($r->url(), 'TOKEN') && $r['recipient']['id'] === 'PSID1' && $r['message']['text'] === 'Yes, 500 Tk' && $r['messaging_type'] === 'RESPONSE');
        $this->assertSame(['sent', 'out1'], [$m->refresh()->status, $m->external_id]);
        $this->assertSame([$this->mgr->id, 0], [$c->refresh()->assigned_to, $c->unread]);

        // Meta না করলে কারণ দেখায়, আবার পাঠানো যায়
        app(SocialInbox::class)->reply($c, 'Again', $this->mgr);
        $f = Msg::where('body', 'Again')->sole();
        app()->call([new SendSocialMessage([$f->id]), 'handle']);
        $this->assertSame('failed', $f->refresh()->status);
        $this->assertStringContainsString('24 hours', $f->error);
        Livewire::actingAs($this->mgr)->test(SocialInboxPage::class)->call('open', $c->id)->assertSee('Send again')->call('retry', $f->id);
        $this->assertSame('queued', $f->refresh()->status);
        app()->call([new SendSocialMessage([$f->id]), 'handle']);
        $this->assertSame('sent', $f->refresh()->status);

        // ২৪ ঘণ্টা পার: উত্তর নয়, নোট চলে
        $c->update(['last_inbound_at' => now()->subHours(25)]);
        Livewire::actingAs($this->mgr)->test(SocialInboxPage::class)->call('open', $c->id)->assertSee('only within 24 hours')->set('reply', 'Late')->call('send')->assertNotified()
            ->set('reply', 'Call her')->call('send', true)->assertSee('Internal note');
        $this->assertSame(0, Msg::where('body', 'Late')->count());
        $this->assertSame('note', Msg::where('body', 'Call her')->value('direction'));

        // Human Agent অনুমোদন থাকলে ৭ দিন
        app(SettingsRepository::class)->set('social.human_agent', '1');
        $this->assertSame('human', app(SocialInbox::class)->window($c));
        $c->update(['last_inbound_at' => now()->subDays(8)]);
        $this->assertSame('closed', app(SocialInbox::class)->window($c));
    }

    public function test_long_text_is_split_without_breaking_bangla(): void
    {
        $text = trim(str_repeat('আমাদের পণ্য ভালো। ', 60));
        $parts = SocialInbox::split(Conv::INSTAGRAM, $text);
        $this->assertGreaterThan(1, count($parts));
        foreach ($parts as $p) {
            $this->assertLessThanOrEqual(1000, strlen($p));
            $this->assertTrue(mb_check_encoding($p, 'UTF-8'));
        }
        $this->assertSame($text, implode(' ', $parts));
        $this->assertSame(['a'], SocialInbox::split(Conv::MESSENGER, ' a '));
        $this->assertCount(3, SocialInbox::split(Conv::MESSENGER, str_repeat('x', 4000)));
    }

    public function test_whatsapp_message_photo_and_delivery_status(): void
    {
        $cust = Customer::create(['name' => 'Karim', 'phone' => '01811111111']);
        $this->wa(['contacts' => [['wa_id' => '8801811111111', 'profile' => ['name' => 'Karim B']]], 'messages' => [
            ['from' => '8801811111111', 'id' => 'wamid.A', 'timestamp' => (string) time(), 'type' => 'image', 'image' => ['id' => 'MEDIA1', 'mime_type' => 'image/jpeg', 'caption' => 'এটা আছে?']],
        ]])->assertOk();
        $c = Conv::sole();
        $this->assertSame(['whatsapp', '01811111111', $cust->id, 'Karim B'], [$c->channel, $c->phone, $c->customer_id, $c->name]);
        $this->assertSame('yes', $cust->refresh()->whatsapp_status);
        Queue::assertPushed(FetchSocialMedia::class);

        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        Http::fake(['graph.facebook.com/*/MEDIA1' => Http::response(['url' => 'https://lookaside.fbsbx.com/whatsapp_business/attachments/?mid=1']), 'lookaside.fbsbx.com/*' => Http::response($png),
            'graph.facebook.com/*/333/messages' => Http::response(['messages' => [['id' => 'wamid.OUT']]])]);
        $m = Msg::sole();
        app()->call([new FetchSocialMedia($m->id), 'handle']);
        $f = $m->refresh()->attachments[0];
        $this->assertSame('image/png', $f['mime']);
        Storage::disk('local')->assertExists($f['path']);
        $url = route('admin.inbox.file', [$m->id, 0]);
        $this->get($url)->assertForbidden();
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden(); // কাস্টমার
        $this->actingAs($this->mgr)->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

        app(SocialInbox::class)->reply($c, 'আছে', $this->mgr);
        $out = Msg::where('direction', 'out')->sole();
        app()->call([new SendSocialMessage([$out->id]), 'handle']);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/333/messages') && $r['to'] === '8801811111111' && $r['text']['body'] === 'আছে' && $r->hasHeader('Authorization', 'Bearer WA-TOKEN'));
        $this->wa(['statuses' => [['id' => 'wamid.OUT', 'status' => 'read']]]);
        $this->wa(['statuses' => [['id' => 'wamid.OUT', 'status' => 'delivered']]]); // দেরিতে আসা — পেছনে যায় না
        $this->assertSame('read', $out->refresh()->status);

        // অন্য নম্বরের মেসেজ নয়; নম্বর ছাড়া (username) কাস্টমার চলে
        $this->wa(['metadata' => ['phone_number_id' => '999'], 'messages' => [['from' => '8801999999999', 'id' => 'w9', 'timestamp' => (string) time(), 'type' => 'text', 'text' => ['body' => 'x']]]]);
        $this->wa(['contacts' => [['user_id' => 'BD.77', 'profile' => ['name' => 'Mita']]], 'messages' => [['from_user_id' => 'BD.77', 'id' => 'w10', 'timestamp' => (string) time(), 'type' => 'text', 'text' => ['body' => 'hello']]]]);
        $this->assertSame(['BD.77', 'Mita', null], array_values(Conv::latest('id')->first()->only(['contact_id', 'name', 'phone'])));
    }

    public function test_media_only_from_meta_and_old_files_are_removed(): void
    {
        $this->fb(['mid' => 'm1', 'attachments' => [['type' => 'image', 'payload' => ['url' => 'https://evil.example/x.jpg']], ['type' => 'image', 'payload' => ['url' => 'javascript:alert(1)']]]]);
        Queue::assertNotPushed(FetchSocialMedia::class);
        $m = Msg::sole();
        $this->assertArrayNotHasKey('url', $m->attachments[1]);
        app()->call([new FetchSocialMedia($m->id), 'handle']);
        Http::assertNothingSent();

        Http::fake(['scontent.xx.fbcdn.net/*' => Http::response('<html><script>1</script></html>')]);
        $m->update(['attachments' => [['type' => 'image', 'url' => 'https://scontent.xx.fbcdn.net/a.jpg']]]);
        app()->call([new FetchSocialMedia($m->id), 'handle']);
        $this->assertArrayNotHasKey('path', $m->refresh()->attachments[0], 'HTML কখনো রাখা হয় না');

        Storage::disk('local')->put('social/1/1-0.jpg', 'x');
        $m->update(['attachments' => [['type' => 'image', 'path' => 'social/1/1-0.jpg', 'mime' => 'image/jpeg']], 'sent_at' => now()->subDays(181)]);
        $this->assertSame(1, app(SocialInbox::class)->pruneMedia());
        Storage::disk('local')->assertMissing('social/1/1-0.jpg');
        $this->assertTrue($m->refresh()->attachments[0]['gone']);
    }

    public function test_instagram_message_deleted_and_page_actions(): void
    {
        $this->fb(['mid' => 'ig1', 'text' => 'Price please 01711111111'], 'IG9', 'instagram', '222');
        $c = Conv::sole();
        $this->assertSame('instagram', $c->channel);
        Http::fake(['graph.facebook.com/*/IG9*' => Http::response(['name' => 'Rina Akter', 'username' => 'rina'])]);
        app()->call([new FetchSocialProfile($c->id), 'handle']);
        $this->assertSame('Rina Akter', $c->refresh()->name);

        $staff = User::factory()->create(['type' => User::TYPE_ADMIN, 'name' => 'Babu']);
        $staff->assignRole(User::ROLE_ORDER_STAFF);
        $p = Livewire::actingAs($this->mgr)->test(SocialInboxPage::class)->assertSee('Rina Akter')->call('open', $c->id)->assertSee('Price please');
        $this->assertSame(0, $c->refresh()->unread, 'খুললেই পড়া');
        $p->callAction('assign', ['assigned_to' => $staff->id]);
        $this->assertSame($staff->id, $c->refresh()->assigned_to);
        $this->assertSame(1, $staff->notifications()->where('data', 'like', '%assigned to you%')->count());
        $p->callAction('phone', ['phone' => '123'])->assertNotified();
        $this->assertSame('01711111111', $c->refresh()->phone);
        $undo = \Filament\Forms\Components\Repeater::fake();
        $p->callAction('saved', ['items' => [['title' => 'Delivery', 'body' => 'Dear {name}, 2 days']]]);
        $undo();
        $this->assertSame('Delivery', CannedReply::sole()->title);
        Livewire::test(SocialInboxPage::class)->call('open', $c->id)->assertSeeHtml('Dear Rina Akter, 2 days');
        $p->call('toggleDone');
        $this->assertSame('done', $c->refresh()->status);
        $this->fb(['mid' => 'ig1', 'is_deleted' => true], 'IG9', 'instagram', '222');
        $this->assertStringContainsString('deleted by the customer', Msg::where('external_id', 'ig1')->value('body'));
        $this->fb(['mid' => 'ig2', 'text' => '<b>new</b>'], 'IG9', 'instagram', '222');
        $this->assertSame('open', $c->refresh()->status, 'নতুন মেসেজে আবার খোলে');
        Livewire::test(SocialInboxPage::class)->assertDontSeeHtml('<b>new</b>');

        Livewire::actingAs($staff)->test(SocialInboxPage::class)->call('open', $c->id)->assertActionHidden('delete');
        Livewire::actingAs($this->mgr)->test(SocialInboxPage::class)->call('open', $c->id)->callAction('delete');
        $this->assertSame([0, 0], [Conv::count(), Msg::count()]);
    }

    public function test_view_only_staff_cannot_reply(): void
    {
        $this->fb(['mid' => 'm1', 'text' => 'Hi']);
        $c = Conv::sole();
        $u = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $u->assignRole(User::ROLE_SHAREHOLDER);
        Livewire::actingAs($u)->test(SocialInboxPage::class)->call('open', $c->id)->assertSee('Hi')->assertDontSee('Write a reply')->set('reply', 'x')->call('send')->assertForbidden();
        $this->assertSame(1, $c->refresh()->unread);
    }

    public function test_create_order_from_conversation(): void
    {
        $this->fb(['mid' => 'm1', 'text' => 'Order korbo 01711111111']);
        $c = Conv::sole();
        $c->update(['name' => 'Rina']);
        $zone = DeliveryZone::create(['name' => 'Dhaka', 'charge' => 60, 'is_active' => true]);
        $product = Product::factory()->create(['price' => 500, 'stock' => 10]);
        $this->actingAs($this->mgr);
        $this->app['request']->query->set('inbox', $c->id);
        Livewire::withQueryParams(['inbox' => $c->id])->test(CreateOrder::class)
            ->assertFormSet(['source' => 'facebook', 'phone' => '01711111111', 'name' => 'Rina'])
            ->fillForm(['address' => 'House 1, Mirpur, Dhaka', 'delivery_zone_id' => $zone->id, 'items' => [['product_id' => $product->id, 'qty' => 1]]])
            ->call('create')->assertHasNoFormErrors();
        $o = \App\Models\Order::sole();
        $this->assertSame('facebook', $o->source);
        $this->assertSame($o->customer_id, $c->refresh()->customer_id);
        $this->assertSame(1, Msg::where('direction', 'system')->where('body', 'Order '.$o->order_no.' created')->count());
    }

    public function test_connect_page_fills_ids(): void
    {
        Http::fake(['graph.facebook.com/*/me*' => Http::sequence()->push(['id' => '555', 'name' => 'My Shop', 'instagram_business_account' => ['id' => '777', 'username' => 'myshop']])
            ->push(['error' => ['code' => 190, 'message' => 'expired']], 400), 'graph.facebook.com/*/555/subscribed_apps' => Http::response(['success' => true])]);
        $s = app(SettingsRepository::class);
        app()->call([new ConnectSocialPage($this->mgr->id), 'handle']);
        $this->assertSame(['555', '777', 'My Shop'], [$s->get('social.page_id'), $s->get('social.instagram_id'), $s->get('social.page_name')]);
        app()->call([new ConnectSocialPage($this->mgr->id), 'handle']);
        $this->assertStringContainsString('expired', $s->get('social.connect_error'));
        $this->assertSame('555', $s->get('social.page_id'), 'ভুল টোকেনে আগের Page মোছে না');
        $this->assertSame(2, $this->mgr->notifications()->count());
    }

    public function test_settings_save_keeps_values_of_switched_off_modules(): void
    {
        $dev = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $dev->assignRole(User::ROLE_SUPER_ADMIN);
        $s = app(SettingsRepository::class);
        $s->set('autocall.message', 'My own message');
        Livewire::actingAs($dev)->test(\App\Filament\Pages\IntegrationSettings::class)->assertSee('Social inbox: Facebook')->set('data.social__human_agent', true)->call('save')->assertHasNoErrors();
        $this->assertSame('1', $s->get('social.human_agent'));
        $this->assertSame('My own message', $s->get('autocall.message'));
        $this->assertSame('PAGE-TOKEN', $s->get('social.page_token'));
    }
}
