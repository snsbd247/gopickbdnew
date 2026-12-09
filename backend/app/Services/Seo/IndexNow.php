<?php

namespace App\Services\Seo;

use App\Jobs\SubmitIndexNow;
use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use App\Services\Settings\SettingsRepository;
use Illuminate\Support\Facades\Http;

/**
 * IndexNow (Bing, Yandex, Seznam, Naver…): প্রোডাক্ট/ক্যাটাগরি/পেজ বদলালে সার্চ ইঞ্জিনকে সাথে সাথে জানানো।
 * key সেটিং-এ (প্রথমবার নিজে তৈরি হয়), আর `/{key}.txt`-এ পাবলিকভাবে দেখানো হয় — IndexNow-এর নিয়মে এটা গোপন নয়।
 * কল সবসময় queue job (`SubmitIndexNow`) দিয়ে, শুধু production-এ আর অনলাইন স্টোর চালু থাকলে।
 */
class IndexNow
{
    public const KEY = 'seo.indexnow_key';

    public const ENABLED = 'seo.indexnow';          // '0' = বন্ধ; খালি = চালু (ডিফল্ট)

    public const ENDPOINT = 'https://api.indexnow.org/indexnow';

    public function __construct(private SettingsRepository $settings) {}

    public function enabled(): bool
    {
        return app()->environment('production')
            && \App\Support\Modules::enabled('storefront')
            && (string) $this->settings->get(self::ENABLED, '1') !== '0';
    }

    /** key না থাকলে তৈরি করে রাখে (৩২ অক্ষরের hex) */
    public function key(): string
    {
        $key = (string) $this->settings->get(self::KEY);
        if (! preg_match('/^[a-f0-9]{32}$/', $key)) {
            $key = bin2hex(random_bytes(16));
            $this->settings->set(self::KEY, $key);
        }

        return $key;
    }

    public static function base(): string
    {
        return rtrim((string) config('app.url'), '/');
    }

    /** একটা পাথের ইংরেজি আর বাংলা দুটো URL */
    public static function urlsFor(string $path): array
    {
        $base = self::base();

        return $path === '/' ? [$base.'/', $base.'/bn'] : [$base.$path, $base.'/bn'.$path];
    }

    /** পাথগুলোর জন্য job পাঠানো (চালু না থাকলে কিছুই নয়) */
    public function queue(array $paths): void
    {
        if (! $this->enabled() || $paths === []) {
            return;
        }
        $urls = collect($paths)->unique()->flatMap(fn ($p) => self::urlsFor($p))->values()->all();
        SubmitIndexNow::dispatch($urls)->afterCommit();
    }

    /** sitemap-এর সব পাথ */
    public function allPaths(): array
    {
        $paths = ['/', '/products'];
        foreach (Category::active()->pluck('slug') as $s) {
            $paths[] = '/category/'.$s;
        }
        foreach (Product::visible()->pluck('slug') as $s) {
            $paths[] = '/product/'.$s;
        }
        foreach (Page::where('is_active', true)->pluck('slug') as $s) {
            $paths[] = '/page/'.$s;
        }

        return $paths;
    }

    /** আসল HTTP কল — শুধু job থেকে। IndexNow একবারে ১০,০০০ URL নেয়। */
    public function submit(array $urls): void
    {
        $host = parse_url(self::base(), PHP_URL_HOST);
        $key = $this->key();
        foreach (array_chunk(array_values(array_unique($urls)), 10000) as $chunk) {
            Http::timeout(20)->acceptJson()->post(self::ENDPOINT, [
                'host' => $host,
                'key' => $key,
                'keyLocation' => self::base().'/'.$key.'.txt',
                'urlList' => $chunk,
            ])->throw();
        }
    }
}
