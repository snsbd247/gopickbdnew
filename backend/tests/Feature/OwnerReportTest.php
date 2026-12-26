<?php

namespace Tests\Feature;

use App\Filament\Pages\GeneralSettings;
use App\Jobs\SendOwnerReport;
use App\Models\Expense;
use App\Models\NotificationLog;
use App\Models\Product;
use App\Models\User;
use App\Services\Inventory\StockService;
use App\Services\Report\OwnerReport;
use App\Services\Sales\StoreSales;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

/** মালিকের দৈনিক রিপোর্ট (মডিউল owner_report, plan.md §১৪.ট-৩) */
class OwnerReportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->admin = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $this->admin->assignRole(User::ROLE_SUPER_ADMIN);
    }

    public function test_sends_once_a_day_after_the_time_only_with_a_number(): void
    {
        Queue::fake();
        $s = app(SettingsRepository::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-26 22:00'));

        // মডিউল বন্ধ → কিছু নয়; চালু কিন্তু নম্বর নেই → কিছু নয়
        $s->set(OwnerReport::PHONES, '01711111111');
        $this->artisan('owner-report:send')->assertSuccessful();
        Modules::save(['owner_report' => true]);
        $s->set(OwnerReport::PHONES, null);
        $this->artisan('owner-report:send')->assertSuccessful();
        Queue::assertNothingPushed();

        // সর্বোচ্চ ৩টা, ভুল নম্বর বাদ
        $s->set(OwnerReport::PHONES, '01711111111, 1234, 01811111111;01911111111
01611111111');
        $this->assertSame(['01711111111', '01811111111', '01911111111'], app(OwnerReport::class)->phones());

        // সময়ের আগে নয়
        $this->travelTo(CarbonImmutable::parse('2026-12-26 21:00'));
        $this->artisan('owner-report:send')->assertSuccessful();
        Queue::assertNothingPushed();

        $this->travelTo(CarbonImmutable::parse('2026-12-26 21:35'));
        $this->artisan('owner-report:send')->assertSuccessful();
        $this->artisan('owner-report:send')->assertSuccessful(); // আজ আর নয়
        Queue::assertPushed(SendOwnerReport::class, 1);
        Queue::assertPushed(SendOwnerReport::class, fn ($j) => count($j->phones) === 3 && str_contains($j->text, 'Sales: Tk 0 (0 orders)'));

        // পরের দিন আবার; test = আজ পাঠানো হলেও
        $this->travelTo(CarbonImmutable::parse('2026-12-27 21:31'));
        $this->artisan('owner-report:send')->assertSuccessful();
        $this->artisan('owner-report:send --test')->assertSuccessful();
        Queue::assertPushed(SendOwnerReport::class, 3);
    }

    public function test_report_numbers_and_delivery_whatsapp_then_sms(): void
    {
        Modules::save(['owner_report' => true, 'pos' => true, 'store_sales' => true, 'expenses' => true, 'hrm' => true]);
        $mgr = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $mgr->assignRole(User::ROLE_MANAGER);
        $p = Product::factory()->create(['price' => 1000, 'sale_price' => null, 'stock' => 10]);
        app(StoreSales::class)->create(['phone' => '01811000222', 'name' => 'Rahim', 'warehouse_id' => app(StockService::class)->defaultWarehouse()->id,
            'items' => [['product_id' => $p->id, 'qty' => 2]], 'sale_type' => 'credit', 'payments' => []], $mgr);
        app(StoreSales::class)->create(['phone' => '01811000333', 'name' => 'Karim', 'warehouse_id' => app(StockService::class)->defaultWarehouse()->id,
            'items' => [['product_id' => $p->id, 'qty' => 1]], 'sale_type' => 'cash', 'payments' => []], $mgr);
        Expense::create(['expense_category_id' => \App\Models\ExpenseCategory::firstOrCreate(['name' => 'Rent'])->id, 'expense_date' => today(), 'amount' => 250, 'method' => 'cash', 'created_by' => $mgr->id]);

        $text = app(OwnerReport::class)->text(CarbonImmutable::today());
        $this->assertStringContainsString('Sales: Tk 3,000 (2 orders)', $text);
        $this->assertStringContainsString('Cash in: Tk 1,000', $text);
        $this->assertStringContainsString('New due: Tk 2,000 | Collected: Tk 0', $text);
        $this->assertStringContainsString('Expenses: Tk 250', $text);
        $this->assertStringContainsString('Low stock:', $text);
        $this->assertStringNotContainsString('৳', $text); // SMS ইউনিকোড নয়

        // WhatsApp প্রথম নম্বরে যায়, দ্বিতীয়তে ব্যর্থ → SMS (লোকালে লগ)
        $s = app(SettingsRepository::class);
        $s->set('whatsapp.enabled', '1');
        $s->set('whatsapp.phone_number_id', '123');
        $s->set('whatsapp.access_token', 'test-token');
        Http::fake(['graph.facebook.com/*' => Http::sequence()
            ->push(['messages' => [['id' => 'wamid.1']]])
            ->push(['error' => ['message' => 'not on WhatsApp', 'code' => 131026]], 400)]);
        (new SendOwnerReport($text, ['01711111111', '01811111111'], null, 'daily_report'))->handle(app(\App\Services\Sms\SmsManager::class), app(\App\Services\Notification\WhatsAppClient::class), $s);
        $this->assertSame(['whatsapp:sent', 'whatsapp:failed', 'sms:sent'],
            NotificationLog::where('template_key', 'owner_report')->orderBy('id')->get()->map(fn ($l) => $l->channel.':'.$l->status)->all());
        Http::assertSent(fn ($r) => ! str_contains(json_encode($r->data()), '\n'));
    }

    public function test_settings_save_and_send_test(): void
    {
        Queue::fake();
        $this->actingAs($this->admin);
        Livewire::test(GeneralSettings::class)->assertDontSee('Owner daily report');
        Modules::save(['owner_report' => true]);

        Livewire::test(GeneralSettings::class)->assertSee('Owner daily report')->assertSet('data.or_time', '21:30')
            ->set('data.site_name', 'Test Shop')->set('data.phone', '01700000000')
            ->set('data.or_time', '20:15')->set('data.or_phones', '+8801711111111, 018 1111 1111')->set('data.or_email', 'owner@example.com')
            ->call('save')->assertHasNoErrors()
            ->callFormComponentAction('or_testAction', 'or_test');

        $s = app(SettingsRepository::class);
        $this->assertSame(['20:15', '01711111111, 01811111111', 'owner@example.com'], [$s->get(OwnerReport::TIME), $s->get(OwnerReport::PHONES), $s->get(OwnerReport::EMAIL)]);
        $this->assertNull($s->get(OwnerReport::LAST_SENT)); // টেস্ট পাঠালে দিনের হিসাব ধরা হয় না
        Queue::assertPushed(SendOwnerReport::class, fn ($j) => $j->email === 'owner@example.com' && count($j->phones) === 2);
    }
}
