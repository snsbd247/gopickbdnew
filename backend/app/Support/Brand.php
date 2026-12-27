<?php

namespace App\Support;

use App\Services\Media\SmallImage;
use App\Services\Settings\SettingsRepository;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * দোকানের ব্র্যান্ড (ফেজ ৯ — White-label): নাম, লোগো, favicon সব সেটিং থেকে।
 * প্রজেক্ট অন্য ক্লায়েন্টকেও দেয়া হবে, তাই কোডে কোনো দোকানের নাম/লোগো লেখা যাবে না।
 *
 * লোগোর সেটিং-এ দুই ধরনের মান থাকতে পারে:
 *  - public disk-এ আপলোড করা ফাইল (যেমন `branding/logo.png`) → storage URL
 *  - `public/` ফোল্ডারের ফাইল (`/images/...` দিয়ে শুরু) → সরাসরি asset URL (ক্লায়েন্ট প্রোফাইল সিডার)
 */
class Brand
{
    public const LOGO = 'brand.logo';             // হেডার/ইনভয়েসের চওড়া লোগো
    public const LOGO_ROUND = 'brand.logo_round'; // ফুটার, অ্যাডমিন, ছোট জায়গা
    public const FAVICON = 'brand.favicon';
    /** অ্যাডমিন মেনুর ওপরের নাম (মালিক 2026-12-23): 'custom' = নিজের লেখা নাম, খালি = কোম্পানির নাম (ডিফল্ট) */
    public const ADMIN_NAME_MODE = 'brand.admin_name_mode';
    public const ADMIN_NAME = 'brand.admin_name';

    public static function settings(): SettingsRepository
    {
        return app(SettingsRepository::class);
    }

    public static function name(): string
    {
        return (string) (self::settings()->get('general.site_name') ?: config('app.name', 'My Shop'));
    }

    /** অ্যাডমিন প্যানেলের সাইডবার আর লগইন পেজে লোগোর পাশের নাম: ডিফল্ট কোম্পানির নাম, সেটিং-এ বাছলে কাস্টম নাম */
    public static function adminName(): string
    {
        $custom = trim((string) self::settings()->get(self::ADMIN_NAME));

        return self::settings()->get(self::ADMIN_NAME_MODE) === 'custom' && $custom !== '' ? $custom : self::name();
    }

    public static function url(?string $value): ?string
    {
        if (! $value) {
            return null;
        }
        if (Str::startsWith($value, ['http://', 'https://'])) {
            return $value;
        }
        if (Str::startsWith($value, '/')) {
            return asset(ltrim($value, '/'));
        }

        return Storage::disk('public')->url($value);
    }

    public static function logo(): ?string
    {
        return self::url(self::settings()->get(self::LOGO));
    }

    public static function logoRound(): ?string
    {
        return self::url(self::settings()->get(self::LOGO_ROUND)) ?? self::logo();
    }

    /** ছবি না থাকলে যা দেখাবে: Main logo (wide) → ছোট লোগো → সাধারণ ছবি (কোনো দোকানের নয়) */
    public static function placeholder(): string
    {
        return self::logo() ?? self::logoRound() ?? asset('images/placeholder.svg');
    }

    public static function favicon(): string
    {
        return self::url(self::settings()->get(self::FAVICON)) ?? self::logoRound() ?? asset('favicon.ico');
    }

    /** নামের প্রথম অক্ষর (লোগো না থাকলে অ্যাডমিনে দেখায়) */
    public static function initial(): string
    {
        return Str::upper(mb_substr(self::name(), 0, 1));
    }

    /** স্টোরফ্রন্টের bootstrap API-র জন্য */
    public static function forApi(): array
    {
        return [
            'name' => self::name(),
            'logo' => self::logo(),
            'logo_round' => self::logoRound(),
            // ওয়েবসাইটের হেডার আর ফুটারে ছোট কপি (না থাকলে null, তখন আসল লোগো)
            'logo_sm' => app(SmallImage::class)->url(self::settings()->get(self::LOGO), SmallImage::LOGO_HEIGHT, byHeight: true),
            'logo_size' => self::logoSize(),
            'logo_round_sm' => app(SmallImage::class)->url(self::settings()->get(self::LOGO_ROUND) ?: self::settings()->get(self::LOGO), 240, byHeight: true),
            'favicon' => self::favicon(),
            'developed_by' => (string) config('app.developed_by') ?: null,
        ];
    }

    /** @return array{0: int, 1: int}|null চওড়া লোগোর মাপ — ছবি আসার আগেই ঠিক জায়গা রাখা যায় (পেজ নড়ে না) */
    private static function logoSize(): ?array
    {
        $path = self::settings()->get(self::LOGO);
        if (! $path || str_contains($path, '..')) {
            return null;
        }
        $file = Storage::disk('public')->path($path);
        $size = is_file($file) ? @getimagesize($file) : false;

        return $size && $size[0] && $size[1] ? [$size[0], $size[1]] : null;
    }
}
