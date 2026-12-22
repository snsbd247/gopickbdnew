<?php

namespace Tests\Feature;

use App\Jobs\SubmitIndexNow;
use App\Models\Category;
use App\Models\Product;
use App\Services\Seo\IndexNow;
use App\Services\Settings\SettingsRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class IndexNowTest extends TestCase
{
    use RefreshDatabase;

    private function product(): Product
    {
        $c = Category::create(['name' => ['en' => 'Lights'], 'slug' => 'lights', 'is_active' => true]);

        return Product::create(['category_id' => $c->id, 'name' => ['en' => 'Torch'], 'slug' => 'torch', 'price' => 500, 'status' => Product::STATUS_ACTIVE, 'approval_status' => 'approved']);
    }

    public function test_product_change_queues_both_language_urls_only_in_production(): void
    {
        Queue::fake();
        $p = $this->product();
        $this->assertCount(0, Queue::pushed(SubmitIndexNow::class), 'create in testing env'); // টেস্ট environment — বন্ধ

        $this->app['env'] = 'production';
        $p->update(['price' => 450]);
        Queue::assertPushed(SubmitIndexNow::class, fn ($j) => in_array(IndexNow::base().'/product/torch', $j->urls, true)
            && ! in_array(IndexNow::base().'/bn/product/torch', $j->urls, true));

        // স্টকের মতো অন্য ঘর বদলালে নয়
        Queue::fake();
        $p->forceFill(['sort' => 5])->save();
        $this->assertCount(0, Queue::pushed(SubmitIndexNow::class), 'sort change: '.json_encode(array_keys($p->getChanges())));

        // অ্যাডমিন থেকে বন্ধ
        app(SettingsRepository::class)->set(IndexNow::ENABLED, '0');
        $p->update(['price' => 400]);
        $this->assertCount(0, Queue::pushed(SubmitIndexNow::class), 'disabled setting');
    }

    public function test_job_posts_to_indexnow_and_key_file_is_served(): void
    {
        Http::fake(['api.indexnow.org/*' => Http::response('', 200)]);
        $this->app['env'] = 'production';

        (new SubmitIndexNow([IndexNow::base().'/product/torch']))->handle(app(IndexNow::class));

        $key = app(SettingsRepository::class)->get(IndexNow::KEY);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $key);
        Http::assertSent(fn ($r) => $r->url() === IndexNow::ENDPOINT && $r['key'] === $key
            && $r['urlList'] === [IndexNow::base().'/product/torch'] && str_ends_with($r['keyLocation'], '/'.$key.'.txt'));

        $this->app['env'] = 'testing';
        $this->get('/'.$key.'.txt')->assertOk()->assertSeeText($key);
        $this->get('/'.str_repeat('a', 32).'.txt')->assertNotFound();
    }
}
