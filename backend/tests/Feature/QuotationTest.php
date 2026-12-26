<?php

namespace Tests\Feature;

use App\Filament\Resources\OrderResource\Pages\CreateOrder;
use App\Filament\Resources\QuotationResource\Pages\CreateQuotation;
use App\Filament\Resources\QuotationResource\Pages\EditQuotation;
use App\Filament\Resources\QuotationResource\Pages\ListQuotations;
use App\Filament\Resources\SaleResource\Pages\CreateSale;
use App\Jobs\SendQuotationSms;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\User;
use App\Services\Quotation\Quotations;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/** Quotation / Estimate (মডিউল quotations, plan.md §১৪.ট-৪) */
class QuotationTest extends TestCase
{
    use RefreshDatabase;

    private User $mgr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Modules::save(['quotations' => true, 'store_sales' => true]);
        $this->mgr = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $this->mgr->assignRole(User::ROLE_MANAGER);
    }

    private function make(Product $p, float $qty = 2, float $discount = 100): Quotation
    {
        return app(Quotations::class)->save(null, ['phone' => '01811000222', 'name' => 'Rahim Traders', 'address' => 'Mirpur 10, Dhaka',
            'items' => [['product_id' => $p->id, 'variant_id' => null, 'qty' => $qty]], 'discount' => $discount], $this->mgr);
    }

    public function test_create_edit_send_and_customer_accepts_from_the_link(): void
    {
        Queue::fake();
        app(SettingsRepository::class)->set(Quotations::TERMS, '50% advance');
        $p = Product::factory()->create(['price' => 1000, 'sale_price' => null, 'stock' => 1]); // স্টক কম হলেও quotation হয়

        Livewire::actingAs($this->mgr, 'web')->test(CreateQuotation::class)->assertFormSet(['terms' => '50% advance'])
            ->fillForm(['phone' => '+8801811000222', 'name' => 'Rahim Traders', 'items' => [['item' => (string) $p->id, 'qty' => 5]], 'discount' => 200])
            ->call('create')->assertHasNoFormErrors();
        $q = Quotation::sole();
        $this->assertSame(['QT-00001', '01811000222', 'draft'], [$q->quote_no, $q->phone, $q->status]);
        $this->assertEquals([5000, 200, 4800], [$q->subtotal, $q->discount, $q->total]);
        $this->assertSame(today()->addDays(7)->toDateString(), $q->valid_until->toDateString());

        // পাঠানোর আগে লিংক কাজ করে না
        $this->get('/q/'.$q->token)->assertNotFound();
        Livewire::actingAs($this->mgr, 'web')->test(ListQuotations::class)->assertCanSeeTableRecords([$q])->callTableAction('send', $q, ['sms' => true]);
        Queue::assertPushed(SendQuotationSms::class, fn ($j) => str_contains($j->message, 'Tk 4,800') && str_contains($j->message, '/q/'.$q->token));

        $this->app['auth']->forgetGuards();
        $this->get('/q/'.$q->token)->assertOk()->assertSee('Accept')->assertSee('50% advance')->assertSee('৳4,800.00')->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertDontSee('window.addEventListener', false);
        $this->post('/q/'.$q->token, ['answer' => 'accept'])->assertRedirect('/q/'.$q->token);
        $this->assertSame('accepted', $q->fresh()->status);
        Queue::assertPushed(\Illuminate\Notifications\SendQueuedNotifications::class, 1); // স্টাফের বেল
        $this->post('/q/'.$q->token, ['answer' => 'reject']); // উত্তর একবারই
        $this->assertSame('accepted', $q->fresh()->status);

        // বদলালে আবার Draft, দাম আবার হিসাব
        Livewire::actingAs($this->mgr, 'web')->test(EditQuotation::class, ['record' => $q->id])->fillForm(['discount' => 0])->call('save')->assertHasNoFormErrors();
        $this->assertSame('draft', $q->fresh()->status);
        $this->assertEquals(5000, $q->fresh()->total);

        // মেয়াদ শেষ
        $q->update(['valid_until' => today()->subDay(), 'status' => 'sent']);
        $this->assertSame('expired', $q->fresh()->state());
        $this->post('/q/'.$q->token, ['answer' => 'accept']);
        $this->assertSame('sent', $q->fresh()->status);

        $this->actingAs($this->mgr, 'web')->get(route('admin.quotations.print', $q->id))->assertOk()->assertSee('QUOTATION');
        $this->actingAs($this->mgr, 'web')->get('/admin/quotations')->assertOk();
        $this->actingAs($this->mgr, 'web')->get('/admin/quotations/create')->assertOk();
        $this->actingAs($this->mgr, 'web')->get('/admin/quotations/'.$q->id.'/edit')->assertOk();
    }

    public function test_convert_to_a_shop_sale(): void
    {
        $p = Product::factory()->create(['price' => 1000, 'sale_price' => null, 'stock' => 10]);
        $q = $this->make($p);
        $p->update(['price' => 1100]); // দাম বেড়েছে → এখনকার দাম, জানানো হয়

        $this->assertStringContainsString('1,900.00', app(Quotations::class)->priceNotice($q, $this->mgr));
        Livewire::withQueryParams(['quotation' => $q->id])->actingAs($this->mgr, 'web')->test(CreateSale::class)
            ->assertSet('data.phone', '01811000222')->assertSet('data.discount', 100)->assertNotified($q->quote_no)
            ->call('save')->assertHasNoFormErrors();
        $o = Order::where('source', Order::SOURCE_STORE)->sole();
        $this->assertEquals(2100, $o->total);
        $this->assertSame(['converted', $o->id], [$q->fresh()->status, $q->fresh()->order_id]);
        $this->assertEquals(8, $p->fresh()->stock);
        $this->assertNull(Quotations::forConvert($q->id)); // দুবার নয়
        $this->expectException(RuntimeException::class);
        app(Quotations::class)->send($q->fresh(), false);
    }

    public function test_convert_to_a_delivery_order_keeps_the_discount(): void
    {
        $z = DeliveryZone::create(['name' => ['en' => 'Inside Dhaka'], 'area_type' => 'inside_dhaka', 'charge' => 60, 'is_active' => true]);
        $p = Product::factory()->create(['price' => 1000, 'sale_price' => null, 'stock' => 10]);
        $q = $this->make($p);
        Livewire::withQueryParams(['quotation' => $q->id])->actingAs($this->mgr, 'web')->test(CreateOrder::class)
            ->assertFormSet(['phone' => '01811000222'])->fillForm(['delivery_zone_id' => $z->id])->call('create')->assertHasNoFormErrors();
        $o = Order::sole();
        $this->assertEquals([100, 1960], [$o->discount, $o->total]); // ২০০০ − ১০০ + ৬০
        $this->assertSame($o->id, $q->fresh()->order_id);
    }

    public function test_discount_limit_and_module_off(): void
    {
        $staff = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $staff->assignRole(User::ROLE_ORDER_STAFF);
        $p = Product::factory()->create(['price' => 1000, 'sale_price' => null, 'stock' => 10]);
        $r = app(Quotations::class)->quote([['product_id' => $p->id, 'variant_id' => null, 'qty' => 1]], 200, null, $staff);
        $this->assertArrayHasKey('discount', $r['errors']); // ১০%-এর বেশি
        $this->assertSame([], app(Quotations::class)->quote([['product_id' => $p->id, 'variant_id' => null, 'qty' => 1]], 200, null, $this->mgr)['errors']);

        $q = $this->make($p);
        app(Quotations::class)->send($q, false);
        Modules::save(['quotations' => false]);
        $this->get('/q/'.$q->token)->assertNotFound();
        $this->actingAs($this->mgr, 'web')->get('/admin/quotations')->assertForbidden();
    }
}
