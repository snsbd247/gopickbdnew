<?php

namespace Tests\Feature;

use App\Models\Banner;
use App\Models\Category;
use App\Models\Product;
use App\Models\Review;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorefrontApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_returns_sections_and_hides_draft_products(): void
    {
        $cat = Category::factory()->create();
        Product::factory()->for($cat)->create(['is_featured' => true]);
        Product::factory()->for($cat)->draft()->create(['is_featured' => true]);
        Banner::create(['position' => 'hero', 'title' => ['en' => 'Hello'], 'image' => 'banners/x.jpg']);

        $res = $this->getJson('/api/home')->assertOk()
            ->assertJsonStructure(['hero', 'promos', 'categories', 'popular', 'sections', 'reviews']);

        $this->assertCount(1, $res->json('popular'));
        $this->assertCount(1, $res->json('hero'));
    }

    public function test_products_in_inactive_category_are_hidden(): void
    {
        $cat = Category::factory()->create(['is_active' => false]);
        Product::factory()->for($cat)->create();

        $this->getJson('/api/products')->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_filter_by_category_includes_sub_categories(): void
    {
        $parent = Category::factory()->create();
        $child = Category::factory()->create(['parent_id' => $parent->id]);
        Product::factory()->for($parent)->create();
        Product::factory()->for($child)->create();
        Product::factory()->create(); // অন্য ক্যাটাগরি

        $this->getJson('/api/products?category='.$parent->slug)->assertOk()->assertJsonPath('meta.total', 2);
    }

    public function test_search_works_and_an_old_bangla_word_still_finds_the_product(): void
    {
        Product::factory()->create(['name' => ['en' => 'Hand-stitched Nakshi Kantha', 'bn' => 'হাতে সেলাই নকশী কাঁথা']]);
        Product::factory()->create(['name' => ['en' => 'Cotton Bed Sheet', 'bn' => 'কটন বিছানার চাদর']]);

        $this->getJson('/api/products?q=kantha')->assertJsonPath('meta.total', 1);
        // v1.39.0: শুধু ইংরেজি — বাংলা শব্দে খুঁজলেও পায়, নাম দেখায় ইংরেজিতে
        $this->getJson('/api/products?q='.urlencode('কাঁথা').'&lang=bn')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'Hand-stitched Nakshi Kantha');
    }

    public function test_price_filter_and_sort_use_effective_price(): void
    {
        Product::factory()->create(['slug' => 'cheap-sale', 'price' => 2000, 'sale_price' => 500]);
        Product::factory()->create(['slug' => 'mid', 'price' => 1000]);
        Product::factory()->create(['slug' => 'expensive', 'price' => 3000]);
        // sale_price দামের চেয়ে বেশি হলে উপেক্ষা হবে
        Product::factory()->create(['slug' => 'bad-sale', 'price' => 1500, 'sale_price' => 9000]);

        $slugs = collect($this->getJson('/api/products?sort=price_asc')->json('data'))->pluck('slug')->all();
        $this->assertSame(['cheap-sale', 'mid', 'bad-sale', 'expensive'], $slugs);

        $this->getJson('/api/products?max_price=1000')->assertJsonPath('meta.total', 2);
    }

    public function test_product_detail_never_exposes_cost_price_and_returns_variants(): void
    {
        $p = Product::factory()->create(['has_variants' => true, 'price' => 1600, 'sale_price' => 1280, 'cost_price' => 700]);
        $p->variants()->create(['options' => ['size' => 'King'], 'price' => 1900, 'sale_price' => 1500, 'stock' => 2]);
        $p->variants()->create(['options' => ['size' => 'Double'], 'stock' => 0]);

        $res = $this->getJson('/api/products/'.$p->slug)->assertOk();

        $this->assertStringNotContainsString('cost_price', $res->getContent());
        // কেনা দাম (৭০০) কোনো ঘরের মান হিসেবে নেই (slug/নামে র‍্যান্ডম সংখ্যা থাকতে পারে, তাই পুরো লেখায় খোঁজা নয়)
        $this->assertSame([], collect(\Illuminate\Support\Arr::dot($res->json('data')))->filter(fn ($v) => is_numeric($v) && (float) $v === 700.0)->all());
        $res->assertJsonPath('data.variants.0.final_price', 1500)
            ->assertJsonPath('data.variants.1.final_price', 1280) // দাম খালি = প্রোডাক্টের সেল দাম
            ->assertJsonPath('data.variants.1.in_stock', false)
            ->assertJsonPath('data.in_stock', true);
    }

    public function test_draft_product_detail_is_404(): void
    {
        $p = Product::factory()->draft()->create();

        $this->getJson('/api/products/'.$p->slug)->assertNotFound();
    }

    public function test_store_is_english_only(): void
    {
        $p = Product::factory()->create(['name' => ['en' => 'Only English']]);
        $q = Product::factory()->create(['name' => ['en' => 'Shirt', 'bn' => 'শার্ট']]);

        $this->getJson('/api/products/'.$q->slug.'?lang=bn')->assertJsonPath('data.name', 'Shirt'); // v1.39.0: ?lang=bn কাজ করে না
        $this->getJson('/api/products/'.$p->slug.'?lang=bn')->assertJsonPath('data.name', 'Only English');
        // পুরোনো ডেটা: নাম শুধু বাংলায় থাকলে ফাঁকা নয়, সেটাই দেখায়
        $old = Product::factory()->create(['name' => ['bn' => 'Old name']]);
        $this->getJson('/api/products/'.$old->slug)->assertJsonPath('data.name', 'Old name');
        $this->getJson('/api/products/'.$q->slug.'?lang=xx')->assertJsonPath('data.name', 'Shirt');
    }

    public function test_only_approved_reviews_count_in_rating(): void
    {
        $p = Product::factory()->create();
        Review::create(['product_id' => $p->id, 'name' => 'A', 'rating' => 4, 'comment' => 'ok', 'status' => 'approved']);
        Review::create(['product_id' => $p->id, 'name' => 'B', 'rating' => 1, 'comment' => 'spam', 'status' => 'pending']);

        $this->getJson('/api/products/'.$p->slug)
            ->assertJsonPath('data.rating', 4)
            ->assertJsonPath('data.reviews_count', 1)
            ->assertJsonCount(1, 'reviews');
    }

    public function test_bootstrap_exposes_only_public_settings(): void
    {
        app(\App\Services\Settings\SettingsRepository::class)->set('general.phone', '01315556633');
        app(\App\Services\Settings\SettingsRepository::class)->set('payment.bkash.app_secret', 'TOP-SECRET', encrypted: true);

        $res = $this->getJson('/api/bootstrap')->assertOk()->assertJsonPath('settings.phone', '01315556633');

        $this->assertStringNotContainsString('TOP-SECRET', $res->getContent());
        $this->assertStringNotContainsString('bkash', $res->getContent());
    }
}
