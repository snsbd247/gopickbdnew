<?php

namespace App\Services\Theme;

use App\Services\Settings\SettingsRepository;

/**
 * ওয়েবসাইটের রং (মালিকের নির্দেশ, 2026-12-02): অ্যাডমিন → Settings → Theme colors।
 * সেটিং `theme.colors` = JSON {field: "#rrggbb"}। স্টোরফ্রন্টের CSS variable (`--color-*`, frontend/src/index.css)
 * সার্ভার পেজ পাঠানোর সময়েই বসিয়ে দেয় (SpaController) — তাই পুরোনো রং ঝলক দেয় না।
 * শুধু যে রং বদলানো হয়েছে সেটা আর তার থেকে বানানো হালকা/গাঢ় শেড পাঠানো হয়; বাকিটা ডিফল্ট থাকে।
 * অ্যাডমিন প্যানেলের রং এখানে বদলায় না।
 */
class ThemeColors
{
    public const KEY = 'theme.colors';

    /** field => [CSS variable, ডিফল্ট, লেবেল, কোথায় লাগে] */
    public const FIELDS = [
        'brand' => ['brand', '#8f2252', 'Main colour', 'Buttons, links, top bar, prices'],
        'brand_dark' => ['brand-dark', '#62052b', 'Dark colour', 'Footer, button hover, cart button'],
        'hero' => ['hero', '#c50f52', 'Banner / highlight', 'Hero banner, offer highlights'],
        'sale' => ['sale', '#e1155a', 'Sale badge', 'Discount badges (-12%), Special Offer'],
        'tint' => ['pink-50', '#fceef3', 'Light background', 'Soft backgrounds behind sections and notes'],
        'ink' => ['ink', '#2a1a22', 'Text colour', 'Headings and body text'],
        'star' => ['star', '#fca10c', 'Rating stars', 'Review stars'],
        'whatsapp' => ['whatsapp', '#25a35a', 'WhatsApp button', 'WhatsApp order buttons'],
    ];

    /**
     * অ্যাডমিন প্যানেলের ধরন (মালিকের অনুরোধ 2026-12-04): `brand` = ওয়েবসাইটের মূল রং থেকে (ডিফল্ট),
     * `mono` = মনোক্রোম — কাঠামো (সাইডবার, বাটন, কার্ড, পটভূমি) এক রঙের ধূসর শেডে; স্ট্যাটাসের রং থাকে।
     * ওয়েবসাইট, ল্যান্ডিং পেজ আর প্রিন্ট বদলায় না।
     */
    public const ADMIN_STYLE = 'theme.admin_style';

    /**
     * ওয়েবসাইটের লেআউট (gopickbd-এর ক্লায়েন্টের অনুরোধ 2026-12-09): `boxed` = কনটেন্ট ১২০০px-এ মাঝখানে (ডিফল্ট),
     * `full` = পুরো স্ক্রিনের চওড়ায়। ল্যান্ডিং পেজ আর অ্যাডমিন বদলায় না।
     */
    public const LAYOUT = 'theme.layout';

    public static function fullWidth(): bool
    {
        return rescue(fn () => app(SettingsRepository::class)->get(self::LAYOUT) === 'full', false, report: false);
    }

    /** মোবাইলে প্রতি সারিতে প্রোডাক্ট (Settings → Theme): '3' হলে ছোট কার্ড, নইলে ২টা */
    public const MOBILE_COLS = 'theme.mobile_cols';

    public static function mobileCols(): int
    {
        return rescue(fn () => app(SettingsRepository::class)->get(self::MOBILE_COLS) === '3', false, report: false) ? 3 : 2;
    }

    /** মনোক্রোমের মূল আর গাঢ় রং (zinc) */
    public const MONO = ['#27272a', '#18181b'];

    public function __construct(private SettingsRepository $settings) {}

    public static function adminMono(): bool
    {
        return rescue(fn () => app(SettingsRepository::class)->get(self::ADMIN_STYLE) === 'mono', false, report: false);
    }

    /** অ্যাডমিনের মূল রং (বাটন, চার্ট, অ্যাভাটার) — মনোক্রোমে ধূসর-কালো */
    public static function adminBrand(): string
    {
        return self::adminMono() ? self::MONO[0] : self::brand();
    }

    /** @return array<string, string> সব ফিল্ড (বদলানো না হলে ডিফল্ট) */
    public function all(): array
    {
        $saved = json_decode((string) $this->settings->get(self::KEY, '{}'), true);
        $saved = is_array($saved) ? $saved : [];
        $out = [];
        foreach (self::FIELDS as $f => [, $default]) {
            $out[$f] = self::valid($saved[$f] ?? null) ? strtolower($saved[$f]) : $default;
        }

        return $out;
    }

    public static function defaults(): array
    {
        return array_map(fn ($d) => $d[1], self::FIELDS);
    }

    public static function valid(mixed $hex): bool
    {
        return is_string($hex) && preg_match('/^#[0-9a-fA-F]{6}$/', $hex) === 1;
    }

    /** শুধু ডিফল্ট থেকে আলাদা আর বৈধ রং সেভ হয় */
    public function save(array $values): void
    {
        $clean = [];
        foreach (self::FIELDS as $f => [, $default]) {
            $v = isset($values[$f]) && is_string($values[$f]) ? strtolower(trim($values[$f])) : null;
            if (self::valid($v) && $v !== $default) {
                $clean[$f] = $v;
            }
        }
        $this->settings->set(self::KEY, $clean ? json_encode($clean) : null);
    }

    public function reset(): void
    {
        $this->settings->set(self::KEY, null);
    }

    /** @return array<string, string> CSS variable (প্রিফিক্স ছাড়া) => রং — শুধু বদলানোগুলো, সাথে তাদের শেড */
    public function variables(): array
    {
        $c = $this->all();
        $d = self::defaults();
        $v = [];
        foreach (self::FIELDS as $f => [$var]) {
            if ($c[$f] !== $d[$f]) {
                $v[$var] = $c[$f];
            }
        }
        // ছাড়ের ব্যাজে সাদা লেখা: কনট্রাস্ট ≥ 4.5 না হওয়া পর্যন্ত রং একটু গাঢ় (সেভ করা মান বদলায় না)
        if (isset($v['sale'])) {
            for ($k = 1.0; $k > 0.5 && self::contrast(self::mix($c['sale'], '#000000', $k), '#ffffff') < 4.5; $k -= 0.04);
            $v['sale'] = $k === 1.0 ? $c['sale'] : self::mix($c['sale'], '#000000', $k);
        }
        // শেডগুলো (ডিফল্ট মানগুলো index.css-এ আছে; বেস রং বদলালে এখান থেকে নতুন শেড)
        if ($c['brand'] !== $d['brand'] || $c['brand_dark'] !== $d['brand_dark']) {
            $v['brand-deep'] = self::mix($c['brand'], $c['brand_dark'], 0.5);
        }
        if ($c['brand'] !== $d['brand']) {
            $v['line'] = self::mix($c['brand'], '#ffffff', 0.13);
            $v['line-strong'] = self::mix($c['brand'], '#ffffff', 0.2);
            $v['pink-100'] = self::mix($c['brand'], '#ffffff', 0.08);
            $v['brand-border'] = self::mix($c['brand'], '#ffffff', 0.25);
            $v['brand-border-strong'] = self::mix($c['brand'], '#ffffff', 0.35);
        }
        if ($c['brand_dark'] !== $d['brand_dark']) {
            $v['on-dark'] = self::mix($c['brand_dark'], '#ffffff', 0.09);
            $v['on-dark-2'] = self::mix($c['brand_dark'], '#ffffff', 0.2);
        }
        if ($c['hero'] !== $d['hero']) {
            $v['brand-soft'] = self::mix($c['hero'], '#ffffff', 0.32);
        }
        if ($c['tint'] !== $d['tint']) {
            $v['pink-25'] = self::mix($c['tint'], '#ffffff', 0.5);
        }
        if ($c['ink'] !== $d['ink']) {
            $v['ink-soft'] = self::mix($c['ink'], '#ffffff', 0.94);
            $v['ink-body'] = self::mix($c['ink'], '#ffffff', 0.85);
            $v['muted'] = self::mix($c['ink'], '#ffffff', 0.76);
            // হালকা লেখা: সাদায় কনট্রাস্ট ≥ 4.5 (WCAG AA) — লেখার রং নিজেই হালকা হলে মিশেল কম
            for ($k = 0.6; $k < 1 && self::contrast(self::mix($c['ink'], '#ffffff', $k), '#ffffff') < 4.5; $k += 0.04);
            $v['muted-2'] = self::mix($c['ink'], '#ffffff', min(1, $k));
        }

        return $v;
    }

    /** <style> ট্যাগ (কিছু বদলানো না থাকলে খালি স্ট্রিং) */
    public function styleTag(): string
    {
        $v = $this->variables();
        if (! $v) {
            return '';
        }
        $css = collect($v)->map(fn ($hex, $var) => '--color-'.$var.':'.$hex)->implode(';');

        return '<style id="nr-theme">:root{'.$css.'}</style>';
    }

    /** মূল রং (প্রিন্ট, চার্ট, অ্যাডমিন) — DB না থাকলে ডিফল্ট */
    public static function brand(): string
    {
        return rescue(fn () => app(self::class)->all()['brand'], self::FIELDS['brand'][1], report: false);
    }

    /**
     * অ্যাডমিন প্যানেলের রং (resources/css/admin-theme.css-এর --nr-* variable) — মূল/গাঢ় রং থেকে শেড।
     * কিছু বদলানো না থাকলে খালি স্ট্রিং (CSS-এর ডিফল্ট থাকে)।
     */
    public function adminStyleTag(): string
    {
        $c = $this->all();
        $d = self::defaults();
        $mono = self::adminMono();
        if (! $mono && $c['brand'] === $d['brand'] && $c['brand_dark'] === $d['brand_dark']) {
            return '';
        }
        [$b, $dark] = $mono ? self::MONO : [$c['brand'], $c['brand_dark']];
        $w = '#ffffff';
        $v = [
            'primary' => $b, 'maroon' => self::mix($b, $dark, 0.45), 'maroon-mid' => self::mix($b, $dark, 0.25), 'maroon-2' => $dark,
            'active' => self::mix($b, $w, 0.85), 'brand-1' => $b, 'brand-2' => self::mix($b, $w, 0.9), 'brand-3' => self::mix($b, $w, 0.78),
            'pink-bg' => self::mix($b, $w, 0.1), 'page' => self::mix($b, $w, 0.04), 'card-border' => self::mix($b, $w, 0.1),
            'tint-1' => self::mix($b, $w, 0.07), 'tint-2' => self::mix($b, $w, 0.14), 'tint-3' => self::mix($b, $w, 0.08),
            'tint-4' => self::mix($b, $w, 0.09), 'tint-5' => self::mix($b, $w, 0.18), 'tint-6' => self::mix($b, $w, 0.2),
        ];

        if ($mono) {
            // লেখা আর হালকা লেখাও নিরপেক্ষ ধূসর (ডিফল্টে লালচে আভা আছে)
            $v += ['text' => '#18181b', 'muted' => '#71717a'];
        }
        // মনোক্রোমে সাজানোর রং (কার্ড, Quick Actions) ধূসর; লাল (সতর্কতা) আর স্ট্যাটাসের রং থাকে
        $monoCss = $mono ? 'html body .nr-stat:nth-child(n):not(.nr-tone-red){background:#f4f4f5}'
            .'html body .nr-stat:nth-child(n):not(.nr-tone-red) .nr-icon-box,html body .nr-icon-box[class*="nr-tone-"]:not(.nr-tone-red){background:#e4e4e7!important;color:#27272a!important}'
            .'html body .nr-stat:nth-child(n):not(.nr-tone-red) .nr-icon-box svg{color:#27272a!important}'
            .'html body .nr-qa a:nth-child(n){background:#f4f4f5!important}html body .nr-qa a:nth-child(n) svg{color:#27272a!important}'
            // মোবাইল ড্যাশবোর্ডের ৩ নম্বর কার্ড আর Orders-এর "Create Order" বাটনের আলাদা রং
            .'html body .nr-dash .nr-stats>.nr-stat:nth-child(n):not(.nr-tone-red){background:#f4f4f5!important;border-color:#e4e4e7!important}'
            .'html body .nr-dash .nr-stats>.nr-stat:nth-child(n):not(.nr-tone-red) .nr-icon-box{background:#e4e4e7!important}'
            .'html body .nr-ol-btn.create{border-color:#27272a;color:#27272a}' : '';

        return '<style id="nr-admin-theme">:root{'.collect($v)->map(fn ($hex, $k) => '--nr-'.$k.':'.$hex)->implode(';').'}'.$monoCss.'</style>';
    }

    /** $a-এর ভাগ $weightA, বাকিটা $b */
    public static function mix(string $a, string $b, float $weightA): string
    {
        [$r1, $g1, $b1] = self::rgb($a);
        [$r2, $g2, $b2] = self::rgb($b);
        $m = fn ($x, $y) => (int) round($x * $weightA + $y * (1 - $weightA));

        return sprintf('#%02x%02x%02x', $m($r1, $r2), $m($g1, $g2), $m($b1, $b2));
    }

    public static function rgb(string $hex): array
    {
        $h = ltrim($hex, '#');

        return [hexdec(substr($h, 0, 2)), hexdec(substr($h, 2, 2)), hexdec(substr($h, 4, 2))];
    }

    /** WCAG কনট্রাস্ট অনুপাত (১–২১) */
    public static function contrast(string $a, string $b): float
    {
        $lum = function (string $hex) {
            $c = array_map(function ($v) {
                $v /= 255;

                return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
            }, self::rgb($hex));

            return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
        };
        [$l1, $l2] = [$lum($a), $lum($b)];

        return round((max($l1, $l2) + 0.05) / (min($l1, $l2) + 0.05), 2);
    }

    /** পড়তে কষ্ট হবে এমন রঙের সতর্কবার্তা */
    public static function warnings(array $c): array
    {
        $w = [];
        foreach (['brand' => 'Main colour', 'brand_dark' => 'Dark colour', 'sale' => 'Sale badge', 'whatsapp' => 'WhatsApp button'] as $f => $label) {
            if (self::valid($c[$f] ?? null) && self::contrast($c[$f], '#ffffff') < 3) {
                $w[] = "{$label}: white text on it will be hard to read (contrast ".self::contrast($c[$f], '#ffffff').':1). Pick a darker colour.';
            }
        }
        if (self::valid($c['ink'] ?? null) && self::contrast($c['ink'], '#ffffff') < 4.5) {
            $w[] = 'Text colour is too light on a white background (contrast '.self::contrast($c['ink'], '#ffffff').':1).';
        }

        return $w;
    }
}
