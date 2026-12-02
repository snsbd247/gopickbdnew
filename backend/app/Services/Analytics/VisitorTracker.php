<?php

namespace App\Services\Analytics;

use App\Models\PageView;
use Illuminate\Support\Str;

/**
 * সাইটের ভিজিটর গণনা (নিজস্ব, কুকি/থার্ড-পার্টি ছাড়া)।
 * - ব্রাউজারের র‍্যান্ডম ID (localStorage) আর সেশন ID আসে; সার্ভারে APP_KEY দিয়ে হ্যাশ করে রাখা হয়।
 * - IP সেভ হয় (মালিকের নির্দেশ, 2026-12-02 — Visitors লগ), ১৮০ দিন পর মুছে যায়। বট/লিংক-প্রিভিউ গোনা হয় না।
 */
class VisitorTracker
{
    public const BOT = '/bot|crawl|spider|slurp|facebookexternalhit|whatsapp|telegram|preview|headless|lighthouse|pingdom|curl|wget|python|httpclient/i';

    public static function isBot(?string $ua): bool
    {
        return ! $ua || preg_match(self::BOT, $ua) === 1;
    }

    public static function device(?string $ua): string
    {
        $ua = (string) $ua;

        return match (true) {
            (bool) preg_match('/ipad|tablet|kindle|silk|(android(?!.*mobile))/i', $ua) => 'tablet',
            (bool) preg_match('/mobi|iphone|ipod|android|opera mini|iemobile/i', $ua) => 'mobile',
            default => 'desktop',
        };
    }

    public static function pageType(string $path): string
    {
        $p = '/'.ltrim(preg_replace('#^/bn(?=/|$)#', '', $path) ?: '/', '/');

        return match (true) {
            $p === '/' => 'home',
            str_starts_with($p, '/product/') => 'product',
            str_starts_with($p, '/category/'), $p === '/products' => 'category',
            str_starts_with($p, '/lp/') => 'landing',
            $p === '/cart' || $p === '/checkout' => 'checkout',
            str_contains($p, '/thank-you') => 'thank_you',
            default => 'other',
        };
    }

    /** কোথা থেকে এসেছে: utm_source থাকলে সেটা, নইলে রেফারার দেখে */
    public static function source(?string $utm, ?string $referrerHost, string $ownHost): string
    {
        if ($utm) {
            $u = Str::lower($utm);

            return match (true) {
                str_contains($u, 'fb') || str_contains($u, 'facebook') || str_contains($u, 'meta') => 'facebook',
                str_contains($u, 'insta') => 'instagram',
                str_contains($u, 'google') => 'google',
                default => Str::limit($u, 40, ''),
            };
        }
        $h = Str::lower((string) $referrerHost);
        if ($h === '' || $h === $ownHost || $h === 'www.'.$ownHost) {
            return 'direct';
        }

        return match (true) {
            str_contains($h, 'facebook') || $h === 'fb.com' || str_contains($h, 'fb.me') || str_contains($h, 'messenger') => 'facebook',
            str_contains($h, 'instagram') => 'instagram',
            str_contains($h, 'google') => 'google',
            str_contains($h, 'youtube') => 'youtube',
            str_contains($h, 'tiktok') => 'tiktok',
            str_contains($h, 'bing') || str_contains($h, 'yahoo') || str_contains($h, 'duckduckgo') => 'search',
            default => 'other',
        };
    }

    /** ব্রাউজার আর OS (সংক্ষেপে) */
    public static function browserOs(?string $ua): array
    {
        $ua = (string) $ua;
        $browser = match (true) {
            (bool) preg_match('/FBAN|FBAV|FB_IAB/i', $ua) => 'Facebook app',
            (bool) preg_match('/Instagram/i', $ua) => 'Instagram app',
            (bool) preg_match('/Edg\//i', $ua) => 'Edge',
            (bool) preg_match('/OPR\/|Opera/i', $ua) => 'Opera',
            (bool) preg_match('/SamsungBrowser/i', $ua) => 'Samsung Internet',
            (bool) preg_match('/UCBrowser/i', $ua) => 'UC Browser',
            (bool) preg_match('/Firefox\//i', $ua) => 'Firefox',
            (bool) preg_match('/Chrome\//i', $ua) => 'Chrome',
            (bool) preg_match('/Safari\//i', $ua) => 'Safari',
            default => 'Other',
        };
        $os = match (true) {
            (bool) preg_match('/Android/i', $ua) => 'Android',
            (bool) preg_match('/iPhone|iPad|iPod/i', $ua) => 'iOS',
            (bool) preg_match('/Windows/i', $ua) => 'Windows',
            (bool) preg_match('/Mac OS X|Macintosh/i', $ua) => 'macOS',
            (bool) preg_match('/Linux/i', $ua) => 'Linux',
            default => 'Other',
        };

        return [$browser, $os];
    }

    public function record(array $data, ?string $ua, ?string $ip = null): void
    {
        if (self::isBot($ua)) {
            return;
        }
        $hash = fn (string $v) => hash_hmac('sha1', $v, (string) config('app.key'));
        $own = (string) parse_url((string) config('app.url'), PHP_URL_HOST);
        $refHost = isset($data['referrer']) ? parse_url((string) $data['referrer'], PHP_URL_HOST) : null;
        $path = '/'.ltrim(Str::limit((string) parse_url((string) $data['path'], PHP_URL_PATH), 250, ''), '/');

        PageView::create([
            'visitor_id' => $hash('v:'.$data['vid']),
            'session_id' => $hash('s:'.$data['sid']),
            'path' => $path,
            'page_type' => self::pageType($path),
            'referrer_host' => $refHost ? Str::limit(Str::lower($refHost), 120, '') : null,
            'source' => self::source($data['utm_source'] ?? null, $refHost ?: null, Str::lower($own)),
            'utm_campaign' => isset($data['utm_campaign']) ? Str::limit((string) $data['utm_campaign'], 100, '') : null,
            'ip' => $ip ? Str::limit($ip, 45, '') : null,
            'referrer' => isset($data['referrer']) && $refHost ? Str::limit((string) $data['referrer'], 255, '') : null,
            'device' => self::device($ua),
            'browser' => self::browserOs($ua)[0],
            'os' => self::browserOs($ua)[1],
            'locale' => in_array($data['lang'] ?? null, ['en', 'bn'], true) ? $data['lang'] : null,
            'created_at' => now(),
        ]);
    }
}
