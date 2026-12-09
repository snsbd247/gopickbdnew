<?php

namespace App\Observers;

use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use App\Services\Seo\IndexNow;
use Illuminate\Database\Eloquent\Model;

/**
 * প্রোডাক্ট/ক্যাটাগরি/পেজ তৈরি, বদল বা মুছলে IndexNow-এ জানানো।
 * শুধু সার্চে দেখা যায় এমন ঘর বদলালে (স্টক বা ভেতরের হিসাব বদলে নয়)।
 */
class IndexNowObserver
{
    private const WATCH = [
        Product::class => ['slug', 'name', 'short_description', 'description', 'seo_title', 'seo_description', 'price', 'sale_price', 'status', 'approval_status', 'category_id', 'brand_id', 'og_image'],
        Category::class => ['slug', 'name', 'seo_title', 'seo_description', 'is_active', 'image'],
        Page::class => ['slug', 'title', 'content', 'is_active'],
    ];

    private const PREFIX = [Product::class => '/product/', Category::class => '/category/', Page::class => '/page/'];

    public function created(Model $m): void
    {
        $this->notify($m);
    }

    // wasRecentlyCreated পরের save-এও true থাকে, তাই created/updated আলাদা
    public function updated(Model $m): void
    {
        if ($m->wasChanged(self::WATCH[$m::class] ?? [])) {
            $this->notify($m);
        }
    }

    private function notify(Model $m): void
    {
        $paths = [self::PREFIX[$m::class].$m->slug];
        // slug বদলালে পুরনোটাও (এখন 404 — সার্চ ইঞ্জিন সরিয়ে দেবে)
        if ($m->wasChanged('slug') && $m->getOriginal('slug')) {
            $paths[] = self::PREFIX[$m::class].$m->getOriginal('slug');
        }
        if ($m instanceof Category) {
            $paths[] = '/products';
        }
        app(IndexNow::class)->queue($paths);
    }

    public function deleted(Model $m): void
    {
        app(IndexNow::class)->queue([self::PREFIX[$m::class].$m->slug]);
    }
}
