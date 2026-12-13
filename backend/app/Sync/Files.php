<?php

namespace App\Sync;

use App\Support\Brand;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * শাখার PC-তে পণ্যের ছবি, লোগো, স্টাফের ছবি — যাতে ইন্টারনেট ছাড়াও দেখা যায়।
 * মূল সাইটের `/storage/...` থেকে শুধু যেগুলো এখানে নেই সেগুলো নামায় (প্রতি দফায় অল্প কিছু)।
 */
class Files
{
    private const EXT = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'avif', 'ico', 'svg'];

    private const SOURCES = ['product_images' => 'path', 'categories' => 'image', 'brands' => 'logo', 'vendors' => 'logo', 'users' => 'avatar'];

    /** @return array<int, string> */
    public static function missing(): array
    {
        $paths = collect([Brand::LOGO, Brand::LOGO_ROUND, Brand::FAVICON])->map(fn ($k) => Brand::settings()->get($k));
        foreach (self::SOURCES as $t => $col) {
            $paths = $paths->merge(DB::table($t)->whereNotNull($col)->pluck($col));
        }
        $disk = Storage::disk('public');

        return $paths->map(fn ($p) => (string) $p)->unique()
            ->filter(fn ($p) => $p !== '' && ! preg_match('~^(https?:|/)|\.\.|\\\\~i', $p)
                && in_array(strtolower(pathinfo($p, PATHINFO_EXTENSION)), self::EXT, true)
                && ! $disk->exists($p))
            ->values()->all();
    }

    /** নামানো ফাইলের সংখ্যা; যেটা মূল সাইটেও নেই সেটা একদিন পরে আবার চেষ্টা */
    public static function fetch(int $limit = 30): int
    {
        $n = 0;
        $base = rtrim((string) Node::get('cloud_url'), '/').'/storage/';
        foreach (self::missing() as $p) {
            if ($n >= $limit) {
                break;
            }
            $skip = 'sync.file.'.md5($p);
            if (Cache::has($skip)) {
                continue;
            }
            $res = Http::timeout(30)->connectTimeout(8)->withOptions(Node::httpOptions())->get($base.implode('/', array_map('rawurlencode', explode('/', $p))));
            if (! $res->successful() || ! str_starts_with((string) $res->header('Content-Type'), 'image/')) {
                Cache::put($skip, 1, now()->addDay());

                continue;
            }
            Storage::disk('public')->put($p, $res->body());
            $n++;
        }

        return $n;
    }
}
