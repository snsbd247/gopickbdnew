<?php

namespace App\Services\Settings;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * সব সেটিংস পড়া/লেখার একমাত্র জায়গা।
 * - গোপন মান (API key, পাসওয়ার্ড) encrypted অবস্থায় DB-তে থাকে।
 * - সব মান একসাথে ক্যাশ হয়; লেখার সময় ক্যাশ মুছে যায়।
 */
class SettingsRepository
{
    private const CACHE_KEY = 'settings.all';

    /** স্টোরফ্রন্টে (পাবলিক API) পাঠানো যাবে এমন key — গোপন কিছু এখানে রাখা যাবে না */
    public const PUBLIC_KEYS = [
        'general.site_name', 'general.tagline_en', 'general.tagline_bn',
        'general.phone', 'general.whatsapp_number', 'general.email',
        'general.address_en', 'general.address_bn',
        'general.facebook_url', 'general.messenger_url', 'general.instagram_url',
        'general.youtube_url', 'general.tiktok_url', 'general.default_locale', 'general.about_en', 'general.about_bn',
        'general.product_whatsapp', 'general.product_call', // প্রোডাক্ট পেজের অর্ডার বাটন ('0' = বন্ধ)
        // মার্কেটিং (ব্রাউজারে লোড হয়; টোকেন নয়)
        'marketing.pixel_id', 'marketing.gtm_id', 'marketing.ga4_id', 'marketing.purchase_on',
    ];

    private ?array $values = null;

    public function get(string $key, mixed $default = null): mixed
    {
        $all = $this->all();

        return array_key_exists($key, $all) && $all[$key] !== null && $all[$key] !== '' ? $all[$key] : $default;
    }

    public function set(string $key, mixed $value, bool $encrypted = false): void
    {
        $group = str_contains($key, '.') ? explode('.', $key, 2)[0] : 'general';
        $stored = $value === null || $value === '' ? null : (string) $value;

        Setting::updateOrCreate(
            ['key' => $key],
            [
                'group' => $group,
                'value' => $stored !== null && $encrypted ? Crypt::encryptString($stored) : $stored,
                'is_encrypted' => $encrypted,
            ],
        );

        $this->flush();
    }

    /** একসাথে অনেকগুলো সেভ: ['key' => value], $encryptedKeys = যেগুলো encrypt হবে */
    public function setMany(array $values, array $encryptedKeys = []): void
    {
        foreach ($values as $key => $value) {
            $this->set($key, $value, in_array($key, $encryptedKeys, true));
        }
    }

    public function publicSettings(): array
    {
        return collect(self::PUBLIC_KEYS)
            ->mapWithKeys(fn (string $k) => [\Illuminate\Support\Str::after($k, '.') => $this->get($k)])
            ->all();
    }

    public function all(): array
    {
        if ($this->values !== null) {
            return $this->values;
        }

        try {
            if (! Schema::hasTable('settings')) {
                return $this->values = [];
            }
        } catch (Throwable) {
            return $this->values = [];
        }

        $rows = Cache::rememberForever(self::CACHE_KEY, fn () => Setting::query()
            ->get(['key', 'value', 'is_encrypted'])
            ->map(fn (Setting $s) => ['key' => $s->key, 'value' => $s->value, 'enc' => $s->is_encrypted])
            ->all());

        $out = [];
        foreach ($rows as $row) {
            $value = $row['value'];
            if ($row['enc'] && $value !== null) {
                try {
                    $value = Crypt::decryptString($value);
                } catch (Throwable) {
                    $value = null; // APP_KEY বদলালে পুরনো encrypted মান পড়া যাবে না
                }
            }
            $out[$row['key']] = $value;
        }

        return $this->values = $out;
    }

    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
        $this->values = null;
    }
}
