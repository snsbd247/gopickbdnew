<?php

namespace Tests\Feature;

use App\Filament\Resources\LandingPageResource\Pages\CreateLandingPage;
use App\Models\DeliveryZone;
use App\Models\IncompleteOrder;
use App\Models\LandingPage;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Seo\MetaInjector;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LandingPageTest extends TestCase
{
    use RefreshDatabase;

    private DeliveryZone $zone;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->zone = DeliveryZone::create(['name' => ['en' => 'Outside Dhaka'], 'area_type' => 'outside_dhaka', 'charge' => 130, 'is_active' => true]);
        $this->product = Product::factory()->create(['price' => 3500, 'sale_price' => 3150, 'stock' => 20]);
    }

    private function page(array $over = []): LandingPage
    {
        return LandingPage::create(array_merge([
            'product_id' => $this->product->id,
            'title' => 'Kantha offer',
            'slug' => 'kantha-offer',
            'locale' => 'bn',
            'status' => LandingPage::PUBLISHED,
            'packages' => [
                ['label' => '১টি', 'qty' => 1, 'price' => 2950],
                ['label' => '২টি কম্বো', 'qty' => 2, 'price' => 5600, 'free_delivery' => true],
            ],
            'sections' => [['type' => 'hero', 'data' => ['heading' => 'খাঁটি নকশী কাঁথা']]],
        ], $over));
    }

    private function order(string $slug, array $extra = [])
    {
        return $this->postJson("/api/landing/{$slug}/order", array_merge([
            'name' => 'রহিমা খাতুন', 'phone' => '01711223344', 'address' => 'গ্রাম: চরপাড়া, ময়মনসিংহ',
            'delivery_zone_id' => $this->zone->id, 'package' => 0,
        ], $extra));
    }

    public function test_published_page_is_served_with_order_form_and_draft_is_hidden(): void
    {
        $this->page();
        $this->getJson('/api/landing/kantha-offer')->assertOk()
            ->assertJsonPath('data.locale', 'en') // v1.39.0: পুরোনো 'bn' পেজও English
            ->assertJsonPath('data.sections.0.type', 'hero')
            ->assertJsonPath('data.sections.1.type', 'order_form') // নিজে থেকে যোগ হয়
            ->assertJsonCount(2, 'data.packages');

        $draft = $this->page(['slug' => 'draft-one', 'status' => LandingPage::DRAFT]);
        $this->getJson('/api/landing/draft-one')->assertNotFound();
        $this->getJson('/api/landing/draft-one?preview='.$draft->previewToken())->assertOk();
        $this->getJson('/api/landing/draft-one?preview=wrong')->assertNotFound();
    }

    public function test_hero_takes_many_photos_and_videos_and_old_single_image_still_works(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public'); \Illuminate\Support\Facades\Storage::disk('public')->put('landing/a.webp', 'x');
        $old = $this->page(['slug' => 'old', 'sections' => [['type' => 'hero', 'data' => ['heading' => 'H', 'subheading' => "এক\nদুই", 'image' => 'landing/a.webp']]]]);
        $this->assertSame(['landing/a.webp'], $old->fresh()->sections[0]['data']['images']);
        $this->assertArrayNotHasKey('image', $old->fresh()->sections[0]['data']);

        $this->seed(RolesSeeder::class);
        $u = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $u->assignRole(User::ROLE_MANAGER);
        $this->actingAs($u);
        $lw = Livewire::test(\App\Filament\Resources\LandingPageResource\Pages\EditLandingPage::class, ['record' => $old->getRouteKey()]);
        $key = array_key_first($lw->get('data.sections'));
        $mp4 = \Illuminate\Http\UploadedFile::fake()->create('demo.mp4', 20000, 'video/mp4'); // ২০ MB — আগের ১২ MB সীমার বেশি
        $lw->set("data.sections.$key.data.images.new1", \Illuminate\Http\UploadedFile::fake()->image('b.png', 300, 300)) // আগেরটার সাথে যোগ
            ->set("data.sections.$key.data.videos.new2", $mp4)
            ->call('save')->assertHasNoFormErrors();

        $d = $old->fresh()->sections[0]['data'];
        $this->assertCount(2, $d['images']);
        $this->assertSame('landing/a.webp', $d['images'][0]);
        $this->assertStringEndsWith('.mp4', $d['videos'][0]);
        $this->getJson('/api/landing/old')->assertOk()
            ->assertJsonCount(2, 'data.sections.0.data.images')
            ->assertJsonPath('data.sections.0.data.subheading', "এক\nদুই")
            ->assertJsonPath('data.sections.0.data.videos.0', \Illuminate\Support\Facades\Storage::disk('public')->url($d['videos'][0]));
    }

    public function test_package_order_uses_package_price_and_is_tagged_as_landing(): void
    {
        $page = $this->page();

        $res = $this->order('kantha-offer', ['package' => 1, 'price' => 1])->assertCreated();

        $order = Order::where('order_no', $res->json('order_no'))->firstOrFail();
        $this->assertSame(Order::SOURCE_LANDING, $order->source);
        $this->assertSame($page->id, $order->landing_page_id);
        $this->assertEquals(5600, $order->subtotal);
        $this->assertEquals(0, $order->delivery_charge); // প্যাকেজে ফ্রি ডেলিভারি
        $this->assertEquals(5600, $order->total);
        $this->assertSame(2.0, $order->items->first()->qty);
        $this->assertSame(18.0, $this->product->fresh()->stock);
        $this->assertStringContainsString('২টি কম্বো', (string) $order->customer_note);
        $this->assertSame('en', $order->locale);
    }

    public function test_single_package_charges_delivery(): void
    {
        $this->page();

        $res = $this->order('kantha-offer', ['package' => 0])->assertCreated();

        $this->assertEquals(2950 + 130, Order::where('order_no', $res->json('order_no'))->value('total'));
    }

    public function test_package_is_required_when_page_has_packages(): void
    {
        $this->page();

        $this->order('kantha-offer', ['package' => null])->assertUnprocessable()->assertJsonValidationErrors('package');
        $this->order('kantha-offer', ['package' => 9])->assertUnprocessable();
    }

    public function test_offer_price_and_free_delivery_without_packages(): void
    {
        $this->page(['packages' => null, 'offer_price' => 2500, 'free_delivery' => true]);

        $res = $this->order('kantha-offer', ['package' => null, 'qty' => 3])->assertCreated();

        $o = Order::where('order_no', $res->json('order_no'))->firstOrFail();
        $this->assertEquals(7500, $o->total);
        $this->assertEquals(0, $o->delivery_charge);
    }

    public function test_quote_matches_order_and_draft_cannot_take_real_orders(): void
    {
        $this->page();
        $this->postJson('/api/landing/kantha-offer/quote', ['package' => 1, 'delivery_zone_id' => $this->zone->id])
            ->assertOk()->assertJsonPath('total', 5600)->assertJsonPath('qty', 2);

        $draft = $this->page(['slug' => 'draft-two', 'status' => LandingPage::DRAFT]);
        $this->postJson('/api/landing/draft-two/order?preview='.$draft->previewToken(), [
            'name' => 'X Y', 'phone' => '01711223344', 'address' => 'Somewhere far away', 'delivery_zone_id' => $this->zone->id, 'package' => 0,
        ])->assertNotFound();
    }

    public function test_visits_are_counted_per_day(): void
    {
        $page = $this->page();

        $this->postJson('/api/landing/kantha-offer/visit')->assertOk();
        $this->postJson('/api/landing/kantha-offer/visit')->assertOk();

        $this->assertSame(2, (int) $page->visits()->sum('visits'));
        $this->assertSame(1, $page->visits()->count());
    }

    public function test_incomplete_order_is_saved_then_marked_converted(): void
    {
        $this->page();

        $this->postJson('/api/incomplete-order', ['phone' => '01711223344', 'name' => 'Rahima', 'landing_slug' => 'kantha-offer',
            'items' => [['product_id' => $this->product->id, 'qty' => 2, 'name' => 'Kantha']]])->assertOk();
        $this->postJson('/api/incomplete-order', ['phone' => '01711223344', 'address' => 'Mymensingh', 'landing_slug' => 'kantha-offer'])->assertOk();

        $this->assertSame(1, IncompleteOrder::count()); // একই নম্বর → আপডেট
        $this->assertSame('landing_page', IncompleteOrder::first()->source);

        $this->order('kantha-offer')->assertCreated();
        $inc = IncompleteOrder::first();
        $this->assertSame(IncompleteOrder::CONVERTED, $inc->status);
        $this->assertNotNull($inc->converted_order_id);

        // ভুল নম্বর চুপচাপ বাদ
        $this->postJson('/api/incomplete-order', ['phone' => '123'])->assertStatus(202);
        $this->assertSame(1, IncompleteOrder::count());
    }

    public function test_landing_meta_tags_are_english_and_keep_the_page_title(): void
    {
        $this->page(['seo_title' => 'বিশেষ অফার: নকশী কাঁথা']);
        $inj = app(MetaInjector::class);
        $html = $inj->inject('<html lang="en"><head><!--app-meta--></head></html>', $inj->resolve('lp/kantha-offer'));

        $this->assertStringContainsString('<html lang="en"', $html); // v1.39.0: শুধু ইংরেজি, দোকানের লেখা শিরোনাম যেমন আছে
        $this->assertStringNotContainsString('lang="bn"', $html);
        $this->assertStringContainsString('বিশেষ অফার: নকশী কাঁথা', $html);
    }

    public function test_manager_can_build_a_landing_page_in_admin(): void
    {
        $this->seed(RolesSeeder::class);
        $u = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $u->assignRole(User::ROLE_MANAGER);
        $this->actingAs($u);

        Livewire::test(CreateLandingPage::class)
            ->fillForm([
                'title' => 'Eid dress',
                'slug' => 'eid-dress',
                'product_id' => $this->product->id,
                'status' => 'published',
                'locale' => 'bn',
                'packages' => [['label' => '১টি', 'qty' => 1, 'price' => 1200, 'free_delivery' => false, 'note' => null]],
                'sections' => [['type' => 'hero', 'data' => ['heading' => 'ঈদ কালেকশন', 'button_text' => 'অর্ডার']]],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $p = LandingPage::where('slug', 'eid-dress')->firstOrFail();
        $this->assertSame('hero', $p->sections[0]['type']);
        $this->assertNotNull($p->published_at);
        $this->getJson('/api/landing/eid-dress')->assertOk();
    }
}
