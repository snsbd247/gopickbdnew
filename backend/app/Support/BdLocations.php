<?php

namespace App\Support;

/**
 * বাংলাদেশের জেলা → উপজেলা/থানা তালিকা (v1.17.0)।
 * ডেটা: resources/data/bd-locations.json — nuhil/bangladesh-geocode (MIT) + ঢাকা/চট্টগ্রাম মেট্রোর থানা হাতে যোগ।
 * কোনো কুরিয়ারের ওপর নির্ভর করে না: Edit Order, Steadfast-এর ঠিকানা আর Pathao-র নাম মেলানোতে ব্যবহার হয়।
 * অর্ডারে ইংরেজি নাম রাখা হয় (কুরিয়ার ইংরেজি পড়ে), দেখানোর সময় পাশে বাংলা।
 */
final class BdLocations
{
    private static ?array $districts = null;

    /** @return array<int, array{en:string, bn:string, upazilas:array<int, array{en:string, bn:string}>}> */
    public static function all(): array
    {
        return self::$districts ??= json_decode((string) file_get_contents(resource_path('data/bd-locations.json')), true)['districts'] ?? [];
    }

    /** Select-এর অপশন: ['Dhaka' => 'Dhaka · ঢাকা', ...] */
    public static function districts(): array
    {
        $out = [];
        foreach (self::all() as $d) {
            $out[$d['en']] = $d['en'].' · '.$d['bn'];
        }

        return $out;
    }

    /** জেলার উপজেলা/থানা: ['Mirpur' => 'Mirpur · মিরপুর', ...] */
    public static function upazilas(?string $district): array
    {
        $d = self::district($district);
        $out = [];
        foreach ($d['upazilas'] ?? [] as $u) {
            $out[$u['en']] = $u['en'].' · '.$u['bn'];
        }

        return $out;
    }

    /** ইংরেজি বা বাংলা নাম দিয়ে জেলা খোঁজা */
    public static function district(?string $name): ?array
    {
        $n = self::norm((string) $name);
        if ($n === '') {
            return null;
        }
        foreach (self::all() as $d) {
            if (self::norm($d['en']) === $n || self::norm($d['bn']) === $n) {
                return $d;
            }
        }

        return null;
    }

    /** জেলার তালিকায় থানার ইংরেজি key (বাংলা/অন্য বানান দিলেও), না থাকলে null */
    public static function upazilaKey(?string $district, ?string $name): ?string
    {
        $n = self::norm((string) $name);
        foreach (self::district($district)['upazilas'] ?? [] as $u) {
            if ($n !== '' && (self::norm($u['en']) === $n || self::norm($u['bn']) === $n)) {
                return $u['en'];
            }
        }

        return null;
    }

    /** "Dhaka" → "Dhaka · ঢাকা" (তালিকায় না থাকলে যেমন আছে) */
    public static function label(?string $name, ?string $district = null): string
    {
        $name = trim((string) $name);
        if ($name === '') {
            return '';
        }
        if ($district === null && $d = self::district($name)) {
            return $d['en'].' · '.$d['bn'];
        }
        foreach (self::district($district)['upazilas'] ?? [] as $u) {
            if (self::norm($u['en']) === self::norm($name) || self::norm($u['bn']) === self::norm($name)) {
                return $u['en'].' · '.$u['bn'];
            }
        }

        return $name;
    }

    /**
     * ঠিকানার লেখা থেকে জেলা/থানা আন্দাজ (শুধু সাজেশন — স্টাফ দেখে ঠিক করে)।
     *
     * @return array{district:?string, upazila:?string}
     */
    public static function guess(?string $address): array
    {
        $text = ' '.mb_strtolower(preg_replace('/[^\p{L}\p{M}\p{N}]+/u', ' ', (string) $address)).' ';
        $best = null;
        $bestLen = 0;
        $district = null;
        foreach (self::all() as $d) {
            $dHit = self::contains($text, $d['en']) || self::contains($text, $d['bn']);
            if ($dHit && ! $district) {
                $district = $d['en'];
            }
            foreach ($d['upazilas'] as $u) {
                foreach ([$u['en'], $u['bn']] as $name) {
                    $len = mb_strlen($name);
                    // জেলার নাম ঠিকানায় থাকলে সেই জেলার থানাকে অগ্রাধিকার
                    $score = $len + ($dHit ? 100 : 0);
                    if ($len >= 4 && $score > $bestLen && self::contains($text, $name)) {
                        $best = [$d['en'], $u['en']];
                        $bestLen = $score;
                    }
                }
            }
        }
        if ($best && (! $district || $district === $best[0] || $bestLen > 100)) {
            return ['district' => $best[0], 'upazila' => $best[1]];
        }
        if (! $district) {
            // বানান একটু আলাদা হলে ("narayangonj", "fotullah")
            $district = self::bestMatch($address, array_combine(array_column(self::all(), 'en'), array_column(self::all(), 'en')));
        }
        $pool = [];
        foreach (self::all() as $d) {
            if (! $district || $d['en'] === $district) {
                foreach ($d['upazilas'] as $u) {
                    $pool[$d['en'].'|'.$u['en']] = $u['en'];
                }
            }
        }
        if ($hit = self::bestMatch($address, $pool)) {
            [$dist, $up] = explode('|', (string) $hit, 2);

            return ['district' => $dist, 'upazila' => $up];
        }

        return ['district' => $district, 'upazila' => null];
    }

    /** কুরিয়ারের ঠিকানা: মূল ঠিকানা + (Area, Thana, District) — যেগুলো আগে থেকে লেখা নেই */
    public static function compose(?string $address, ?string $area, ?string $upazila, ?string $district): string
    {
        $address = trim((string) $address, " \t\n\r,");
        $text = ' '.mb_strtolower(preg_replace('/[^\p{L}\p{M}\p{N}]+/u', ' ', $address)).' ';
        $parts = [];
        foreach ([$area, $upazila, $district] as $p) {
            $p = trim((string) $p);
            if ($p !== '' && ! self::contains($text, $p)) {
                $parts[] = $p;
            }
        }

        return implode(', ', array_filter([$address, ...$parts], fn ($x) => $x !== ''));
    }

    /**
     * ঠিকানার সাথে সবচেয়ে মেলে এমন নাম (key ফেরত) — ৩ ধাপ:
     * ১) হুবহু শব্দ (লম্বা নাম আগে) ২) স্পেস ছাড়া ("Maniknagar" = "Manik Nagar")
     * ৩) ছোটখাটো বানান ভুল ("khilket" ≈ "Khilkhet", "chokbazar" ≈ "ChawkBazar") — ৬+ অক্ষর, ১-২ অক্ষরের তফাত।
     * নামের ব্র্যাকেটের অংশ বাদ ("Kotwali (Dhaka)" → "Kotwali")।
     *
     * @param  array<int|string, string>  $names  key => নাম
     */
    public static function bestMatch(?string $address, array $names, bool $fuzzy = true): int|string|null
    {
        $words = array_values(array_filter(explode(' ', trim(mb_strtolower(preg_replace('/[^\p{L}\p{M}\p{N}]+/u', ' ', (string) $address))))));
        if (! $words) {
            return null;
        }
        $text = ' '.implode(' ', $words).' ';
        $joined = implode('', $words);
        $grams = $words;
        foreach ($words as $i => $w) {
            if (isset($words[$i + 1])) {
                $grams[] = $w.$words[$i + 1];
            }
        }
        $clean = [];
        foreach ($names as $k => $n) {
            $base = trim(preg_replace('/\(.*?\)/u', '', (string) $n));
            if ($base !== '' && ! preg_match('/^(lost|on-?demand|pathao|document|bulk merchant|central)/i', $base)) {
                $clean[$k] = [$base, self::norm($base)];
            }
        }
        foreach ([1, 2, 3] as $tier) {
            if ($tier === 3 && ! $fuzzy) {
                break;
            }
            $best = null;
            $score = -1;
            foreach ($clean as $k => [$base, $n]) {
                $len = mb_strlen($n);
                $s = match ($tier) {
                    1 => $len >= 4 && self::contains($text, $base) ? $len : -1,
                    2 => $len >= 6 && str_contains($joined, $n) ? $len : -1,
                    3 => $len >= 6 && preg_match('/^[a-z0-9]+$/', $n) ? self::fuzzyScore($grams, $n) : -1,
                };
                if ($s > $score) {
                    [$best, $score] = [$k, $s];
                }
            }
            if ($best !== null && $score >= 0) {
                return $best;
            }
        }

        return null;
    }

    /** শব্দ/জোড়া-শব্দের সাথে বানানের তফাত: ১ (৬–৮ অক্ষর) বা ২ (৯+), মিললে নামের দৈর্ঘ্য − তফাত×১০ */
    private static function fuzzyScore(array $grams, string $n): int
    {
        $len = strlen($n);
        $max = $len >= 9 ? 2 : 1;
        $best = -1;
        foreach ($grams as $g) {
            if (abs(strlen($g) - $len) > $max || ! preg_match('/^[a-z0-9]+$/', $g)) {
                continue;
            }
            $d = levenshtein($g, $n);
            if ($d <= $max) {
                $best = max($best, 100 + $len - $d * 10);
            }
        }

        return $best;
    }

    /** ঠিকানার লেখায় নামটা আলাদা শব্দ হিসেবে আছে কি না */
    public static function mentions(?string $address, string $name): bool
    {
        return self::contains(' '.mb_strtolower(preg_replace('/[^\p{L}\p{M}\p{N}]+/u', ' ', (string) $address)).' ', $name);
    }

    private static function contains(string $haystack, string $name): bool
    {
        $needle = trim(mb_strtolower(preg_replace('/[^\p{L}\p{M}\p{N}]+/u', ' ', $name)));

        return $needle !== '' && str_contains($haystack, ' '.$needle.' ');
    }

    /** তুলনার জন্য: ছোট হাতের অক্ষর, চিহ্ন/স্পেস বাদ */
    public static function norm(string $s): string
    {
        return preg_replace('/[^\p{L}\p{M}\p{N}]+/u', '', mb_strtolower(trim($s)));
    }
}
