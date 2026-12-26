<?php

namespace Tests\Feature;

use App\Filament\Pages\AiAssistantPage;
use App\Filament\Pages\IntegrationSettings;
use App\Filament\Pages\SocialInboxPage;
use App\Filament\Resources\ProductResource\Pages\CreateProduct;
use App\Filament\Resources\TicketResource\Pages\ViewTicket;
use App\Models\AiRequest;
use App\Models\Order;
use App\Models\Product;
use App\Models\SocialConversation as Conv;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Ai\AiClient;
use App\Services\Ai\Assistant;
use App\Services\Ai\ShopTools;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/** AI assistant (মডিউল ai_assistant, v1.48.0) — Anthropic-এর সব কল Http::fake */
class AiAssistantTest extends TestCase
{
    use RefreshDatabase;

    private User $mgr;

    /** @var array<int, array> পাঠানো অনুরোধগুলো */
    private array $sent = [];

    private ?array $answers = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->mgr = $this->staff(User::ROLE_MANAGER);
        Modules::save(['ai_assistant' => true, 'helpdesk' => true, 'social_inbox' => true]);
        $this->key();
        Http::preventStrayRequests();
    }

    private function staff(string $role): User
    {
        $u = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $u->assignRole($role);

        return $u;
    }

    private function order(array $a): Order
    {
        $c = \App\Models\Customer::firstOrCreate(['phone' => '01711111234'], ['name' => 'Rina']);

        return Order::create($a + ['customer_id' => $c->id, 'order_no' => 'GP-261227-7', 'source' => 'website', 'name' => 'Rina', 'phone' => '01711111234', 'address' => 'Dhaka', 'subtotal' => 900, 'delivery_charge' => 0,
            'discount' => 0, 'total' => 900, 'advance_paid' => 0, 'cod_amount' => 900, 'payment_method' => 'cod', 'payment_status' => 'unpaid']);
    }

    private function key(array $more = []): void
    {
        app(SettingsRepository::class)->setMany(['ai.api_key' => 'sk-test-key'] + $more, ['ai.api_key']);
    }

    /** একের পর এক উত্তর: লেখা = শেষ উত্তর, অ্যারে = টুল কল [নাম, ইনপুট] */
    private function claude(string|array ...$answers): void
    {
        [$this->sent, $this->answers, $first] = [[], $answers, $this->answers === null];
        $first && Http::fake(['api.anthropic.com/*' => function (HttpRequest $r) {
            $this->sent[] = $r->data();
            $a = array_shift($this->answers) ?? 'end';
            if (isset($a['status'])) {
                return Http::response(['type' => 'error', 'error' => ['type' => 'x', 'message' => $a['message'] ?? 'no']], $a['status']);
            }

            return Http::response(['id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-6', 'stop_sequence' => null,
                'stop_reason' => $a['stop'] ?? (is_array($a) ? 'tool_use' : 'end_turn'),
                'content' => is_array($a) ? (isset($a['stop']) ? [] : [['type' => 'thinking', 'thinking' => '', 'signature' => 'SIG'], ['type' => 'tool_use', 'id' => 'tu_'.count($this->sent), 'name' => $a[0], 'input' => $a[1]]]) : [['type' => 'text', 'text' => $a, 'citations' => null]],
                'usage' => ['input_tokens' => 1000, 'output_tokens' => 100, 'cache_read_input_tokens' => 0, 'cache_creation_input_tokens' => 0]]);
        }]);
    }

    public function test_module_off_or_no_key_means_no_ai_anywhere(): void
    {
        $this->actingAs($this->mgr)->get('/admin/assistant')->assertOk()->assertSee('Which products sold');
        app(SettingsRepository::class)->setMany(['ai.api_key' => null], ['ai.api_key']);
        $this->get('/admin/assistant')->assertOk()->assertSee('needs an API key')->assertDontSee('Which products sold');
        $this->assertFalse(AiClient::ready());
        Livewire::test(CreateProduct::class)->assertDontSee('Write with AI');
        $this->expectExceptionMessage('not set up');
        try {
            app(Assistant::class)->ask('Sales today?', [], $this->mgr);
        } finally {
            $this->key();
            Modules::save(['ai_assistant' => false]);
            $this->assertFalse(AiClient::ready());
            $this->assertFalse(AiAssistantPage::canAccess());
        }
    }

    public function test_product_text_fills_the_form_without_saving(): void
    {
        $this->actingAs($this->mgr);
        $this->claude(json_encode(['description' => '<p onclick="x()">Soft <strong>cotton</strong>.</p><script>bad()</script><ul><li>Red</li></ul>', 'short_description' => 'Soft cotton shirt.', 'seo_title' => str_repeat('T', 90), 'seo_description' => 'About it']));
        Livewire::test(CreateProduct::class)->assertSee('Write with AI')
            ->fillForm(['name.en' => 'Red Shirt', 'price' => 550, 'short_description.en' => 'Mine'])
            ->callFormComponentAction('aiWriteAction', 'aiWrite', ['notes' => '100% cotton, call 01711-111234', 'fields' => ['description', 'seo_title']])
            ->assertHasNoFormErrors()
            ->assertFormSet(function (array $s) {
                $this->assertStringContainsString('<strong>cotton</strong>', $s['description']['en']);
                $this->assertStringNotContainsString('script', $s['description']['en']);
                $this->assertStringNotContainsString('onclick', $s['description']['en']);
                $this->assertSame(70, mb_strlen($s['seo_title']['en']));
                $this->assertSame('Mine', $s['short_description']['en']); // বাছা হয়নি → যেমন ছিল
            });
        $this->assertSame(0, Product::count());
        $r = $this->sent[0];
        $this->assertSame('claude-opus-5-6', $r['model']);
        $this->assertSame('default', $r['fallbacks']);
        $this->assertSame('low', $r['output_config']['effort']);
        $this->assertSame('json_schema', $r['output_config']['format']['type']);
        $this->assertStringContainsString('Red Shirt', $r['messages'][0]['content']);
        $this->assertStringContainsString('100% cotton', $r['messages'][0]['content']);
        $this->assertStringNotContainsString('550', $r['messages'][0]['content']);
        $this->assertStringNotContainsString('01711', json_encode($r));
        Http::assertSent(fn (HttpRequest $q) => $q->hasHeader('Authorization', 'Bearer sk-test-key') && str_contains($q->header('anthropic-beta')[0] ?? '', 'server-side-fallback'));
        $log = AiRequest::sole();
        $this->assertSame(['product', 'end_turn', $this->mgr->id, 1000, 100], [$log->feature, $log->status, $log->user_id, $log->input_tokens, $log->output_tokens]);
        $this->assertEqualsWithDelta(0.006, $log->cost_usd, 0.00001); // 1000×$4 + 100×$20 প্রতি 1M
    }

    public function test_ask_runs_a_report_and_keeps_the_chat(): void
    {
        $this->actingAs($this->mgr);
        $p = Product::factory()->create(['name' => ['en' => 'Blue Mug'], 'price' => 300]);
        $o = $this->order(['status' => 'delivered', 'total' => 900]);
        $o->items()->create(['product_id' => $p->id, 'product_name' => 'Blue Mug 01711111234', 'unit_price' => 300, 'qty' => 3, 'line_total' => 900]);
        $d = now()->toDateString();
        $this->claude(['run_report', ['report' => 'sales.product', 'from' => $d, 'to' => $d]], "**Blue Mug** sold most.\n\n| Product | Qty |\n|---|---|\n| Blue Mug | 3 |\n\n<img src=x onerror=alert(1)> [x](https://evil.test)", 'Yes.');
        $page = Livewire::test(AiAssistantPage::class)->set('question', 'এ মাসে কোন পণ্য বেশি বিক্রি হলো?')->call('ask')
            ->assertSet('question', '')->assertSeeHtml('<strong>Blue Mug</strong>')->assertSeeHtml('<td>3</td>')->assertDontSeeHtml('<img src=x')->assertDontSeeHtml('https://evil.test');
        $this->assertCount(2, $this->sent);
        $tool = collect($this->sent[0]['tools'])->firstWhere('name', 'run_report');
        $this->assertTrue($tool['strict']);
        $this->assertContains('sales.product', $tool['input_schema']['properties']['report']['enum']);
        [, $asst, $res] = $this->sent[1]['messages'];
        $this->assertSame('SIG', $asst['content'][0]['signature']); // thinking ব্লক হুবহু ফেরত
        $this->assertSame('tu_1', $res['content'][0]['tool_use_id']);
        $this->assertStringContainsString('Blue Mug', $res['content'][0]['content']);
        $this->assertStringContainsString('৳900', $res['content'][0]['content']);
        $this->assertStringContainsString('TOTAL', $res['content'][0]['content']);
        $this->assertStringNotContainsString('01711111234', json_encode($this->sent));
        $page->set('question', 'Sure?')->call('ask');
        $this->assertSame(['user', 'assistant', 'user'], array_column($this->sent[2]['messages'], 'role')); // আগের প্রশ্নোত্তর লেখা হিসেবে
        $this->assertCount(2, $page->get('chat'));
        $page->call('clear')->assertSet('chat', []);
        $this->assertSame(3, AiRequest::where('feature', 'ask')->count());
    }

    public function test_tools_follow_the_users_own_permissions(): void
    {
        $cashier = $this->staff(User::ROLE_CASHIER);
        $this->actingAs($cashier);
        $this->get('/admin/assistant')->assertForbidden();
        $this->assertArrayNotHasKey('money.profit', ShopTools::reports());
        $this->assertNotContains('order_status', array_column(ShopTools::forUser($cashier), 'name'));
        $t = app(ShopTools::class);
        $d = now()->toDateString();
        $this->assertStringContainsString('may not see', $t->run('run_report', ['report' => 'money.profit', 'from' => $d, 'to' => $d], ['run_report'])[0]);
        $this->assertTrue($t->run('order_status', ['order_no' => '1'], ['find_products'])[1]); // না-দেয়া টুল চলে না
        $this->actingAs($this->mgr);
        $this->assertStringContainsString('YYYY-MM-DD', $t->run('run_report', ['report' => 'sales.daily', 'from' => 'yesterday', 'to' => $d], ['run_report'])[0]);
        $this->assertStringContainsString('3 years', $t->run('run_report', ['report' => 'sales.daily', 'from' => '2010-01-01', 'to' => $d], ['run_report'])[0]);
        foreach (array_keys(ShopTools::reports()) as $r) { // প্রতিটা রিপোর্ট লেখায় বদলায়
            [$text, $bad] = $t->run('run_report', ['report' => $r, 'from' => $d, 'to' => $d], ['run_report']);
            $this->assertFalse($bad, "$r: $text");
        }
        $o = $this->order(['status' => 'pending']);
        $this->assertStringContainsString($o->order_no, $t->run('order_status', ['order_no' => '#'.$o->order_no], ['order_status'])[0]);
    }

    public function test_suggest_reply_in_the_inbox_only_fills_the_box(): void
    {
        $this->actingAs($this->mgr);
        Product::factory()->create(['name' => ['en' => 'Blue Mug'], 'price' => 300, 'stock' => 5]);
        $c = Conv::create(['channel' => 'messenger', 'contact_id' => 'P1', 'name' => 'Rina', 'phone' => '01711111234', 'status' => Conv::OPEN, 'last_message_at' => now(), 'last_inbound_at' => now()]);
        $c->messages()->create(['direction' => 'in', 'body' => 'Blue mug er dam koto? ০১৭১১১১১২৩৪', 'sent_at' => now()]);
        $c->messages()->create(['direction' => 'note', 'body' => 'secret staff note', 'sent_at' => now()]);
        $this->claude(['find_products', ['query' => 'mug']], 'Blue Mug er dam 300 Tk.');
        Livewire::test(SocialInboxPage::class)->call('open', $c->id)->assertSee('Suggest reply')->call('suggest')->assertSet('reply', 'Blue Mug er dam 300 Tk.');
        $this->assertSame(2, $c->messages()->count()); // কিছু পাঠায়নি
        $all = json_encode($this->sent, JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('01*******৩৪', $all);
        $this->assertStringNotContainsString('secret staff note', $all);
        $this->assertStringNotContainsString('Rina', $all);
        $this->assertStringContainsString('Blue Mug | price 300 Tk | in stock', $all);
        $this->assertSame(['find_products'], array_column($this->sent[0]['tools'], 'name'));

        $view = $this->staff(User::ROLE_SHAREHOLDER);
        $this->actingAs($view);
        Livewire::test(SocialInboxPage::class)->call('open', $c->id)->assertDontSee('Suggest reply')->call('suggest')->assertForbidden();
    }

    public function test_suggest_reply_in_helpdesk(): void
    {
        $this->actingAs($this->mgr);
        $t = Ticket::create(['no' => 'T-1', 'name' => 'Rina', 'phone' => '01711111234', 'subject' => 'Late order', 'category' => 'order', 'status' => Ticket::OPEN, 'priority' => 'normal', 'source' => 'admin']);
        $t->messages()->create(['author' => 'customer', 'body' => 'Where is my order?']);
        $this->claude('We will check and call you.');
        Livewire::test(ViewTicket::class, ['record' => $t->getRouteKey()])->assertSee('Suggest reply')->call('suggest')->assertSet('reply', 'We will check and call you.');
        $this->assertSame(1, $t->messages()->count());
        $this->assertStringContainsString('Late order', $this->sent[0]['system']);
    }

    public function test_limits_errors_and_refusals(): void
    {
        $ask = function () {
            try {
                return app(Assistant::class)->ask('Sales today?', [], $this->mgr);
            } catch (\RuntimeException $e) {
                return $e->getMessage();
            }
        };
        $this->actingAs($this->mgr);
        $this->claude(['status' => 401], ['stop' => 'refusal'], ['stop' => 'max_tokens'], ['stop' => 'schema_enforcement_failed'], ['status' => 404], ['status' => 400, 'message' => 'Your credit balance is too low']);
        $this->assertStringContainsString('key is not right', $ask());
        $this->assertStringContainsString('did not want', $ask());
        $this->assertStringContainsString('too long', $ask());
        $this->assertStringContainsString('not complete', $ask());
        $this->assertStringContainsString('another model', $ask());
        $this->assertStringContainsString('no credit', $ask());
        $this->assertSame(3, AiRequest::where('status', 'failed')->count());
        $this->assertStringNotContainsString('sk-test', AiRequest::pluck('error')->implode(' '));

        $this->claude(...array_fill(0, 20, ['find_products', ['query' => 'x']])); // থামেই না → সীমায় থামে
        $this->assertStringContainsString('too many steps', $ask());
        $this->assertCount(6, $this->sent);

        $this->claude('Fine.');
        $this->key(['ai.monthly_requests' => (string) AiRequest::count()]);
        $this->assertStringContainsString('limit is used up', $ask());
        $this->assertCount(0, $this->sent);
        AiRequest::query()->update(['created_at' => now()->subMonth()->startOfMonth()]); // নতুন মাস → আবার চলে
        $this->assertSame('Fine.', $ask());
        AiRequest::create(['feature' => 'ask', 'model' => 'x', 'status' => 'end_turn', 'cost_usd' => 10]);
        $this->key(['ai.monthly_requests' => '500']);
        $this->assertStringContainsString('limit is used up', $ask());

        // Haiku-তে server-side fallback নেই
        $this->key(['ai.model' => 'claude-haiku-5-5', 'ai.monthly_usd' => '100']);
        $this->claude('Fine.');
        $ask();
        $this->assertSame('claude-haiku-5-5', $this->sent[0]['model']);
        $this->assertArrayNotHasKey('fallbacks', $this->sent[0]);
    }

    public function test_settings_keep_the_key_secret(): void
    {
        $sa = $this->staff(User::ROLE_SUPER_ADMIN);
        $this->actingAs($sa);
        $p = Livewire::test(IntegrationSettings::class)->assertSee('AI assistant (Claude)')->assertDontSee('sk-test-key')
            ->assertSet('data.ai__model', 'claude-opus-5-6')->assertSet('data.ai__monthly_requests', 500);
        $p->set('data.ai__model', 'claude-sonnet-5-6')->set('data.ai__monthly_usd', 25)->call('save')->assertHasNoFormErrors();
        $s = app(SettingsRepository::class);
        $this->assertSame('sk-test-key', $s->get('ai.api_key'));
        $this->assertSame('claude-sonnet-5-6', app(AiClient::class)->model());
        $this->assertEquals(25, app(AiClient::class)->usage()['max_usd']);
        $this->assertStringNotContainsString('sk-test-key', json_encode(\DB::table('settings')->get()));
    }

    public function test_mask_hides_phone_numbers_only(): void
    {
        $this->assertSame('Call 01*******34 or 01*******34, total 12500, order 260112345', AiClient::mask('Call +8801711-111234 or 01711 111 234, total 12500, order 260112345'));
    }
}
