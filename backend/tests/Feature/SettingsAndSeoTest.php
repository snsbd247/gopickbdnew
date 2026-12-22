<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Setting;
use App\Services\Seo\MetaInjector;
use App\Services\Settings\SettingsRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingsAndSeoTest extends TestCase
{
    use RefreshDatabase;

    public function test_encrypted_settings_are_not_stored_in_plain_text(): void
    {
        $repo = app(SettingsRepository::class);
        $repo->set('courier.pathao.client_secret', 'abc-123-secret', encrypted: true);

        $raw = Setting::where('key', 'courier.pathao.client_secret')->value('value');
        $this->assertNotSame('abc-123-secret', $raw);
        $this->assertStringNotContainsString('abc-123-secret', (string) $raw);

        $repo->flush();
        $this->assertSame('abc-123-secret', $repo->get('courier.pathao.client_secret'));
    }

    public function test_meta_injector_sets_product_og_tags_and_escapes_html(): void
    {
        $p = Product::factory()->create(['name' => ['en' => 'Sheet "Deluxe" <b>', 'bn' => 'চাদর']]);
        $html = '<!doctype html><html lang="en"><head><title>x</title><!--app-meta--></head><body></body></html>';
        $inj = app(MetaInjector::class);

        $out = $inj->inject($html, $inj->resolve('product/'.$p->slug));
        $this->assertStringContainsString('og:title" content="Sheet &quot;Deluxe&quot; &lt;b&gt;', $out);
        $this->assertStringContainsString('og:type" content="product"', $out);
        $this->assertStringNotContainsString('<title>x</title>', $out);

        // English only (v1.39.0): পুরোনো /bn ঠিকানাতেও English, বাংলা বিকল্প লিংক নেই
        $bn = $inj->inject($html, $inj->resolve('bn/product/'.$p->slug));
        $this->assertStringNotContainsString('<html lang="bn"', $bn);
        $this->assertStringNotContainsString('চাদর', $bn);
        $this->assertStringNotContainsString('hreflang="bn"', $bn);
    }

    public function test_unknown_product_falls_back_to_site_meta(): void
    {
        $inj = app(MetaInjector::class);
        $meta = $inj->resolve('product/does-not-exist');

        $this->assertSame('website', $meta['type']);
    }

    public function test_newsletter_subscribe_and_honeypot(): void
    {
        $this->postJson('/api/newsletter', ['email' => 'Test@Example.com'])->assertOk();
        $this->postJson('/api/newsletter', ['email' => 'test@example.com'])->assertOk(); // ডুপ্লিকেট ঠিক আছে
        $this->assertDatabaseCount('newsletter_subscribers', 1);

        $this->postJson('/api/newsletter', ['email' => 'bot@example.com', 'website' => 'spam'])->assertUnprocessable();
        $this->postJson('/api/newsletter', ['email' => 'not-an-email'])->assertUnprocessable();
    }

    public function test_api_routes_are_not_swallowed_by_spa(): void
    {
        $this->getJson('/api/does-not-exist')->assertNotFound();
    }
}
