<?php

namespace App\Support;

use App\Services\Settings\SettingsRepository;

/**
 * Android অ্যাপ (TWA — ওয়েবসাইটটাই অ্যাপের ভেতরে, v1.41.0)।
 * দুটো অ্যাপ: কাস্টমার (দোকান) আর স্টাফ (অ্যাডমিন প্যানেল)। প্যাকেজের নাম আর সাইনিং key-র
 * SHA-256 ফিঙ্গারপ্রিন্ট অ্যাডমিন সেটিং থেকে — কোডে কোনো দোকানের কিছু নেই।
 * /.well-known/assetlinks.json দিয়ে Android বুঝে অ্যাপটা এই সাইটের, তখন ব্রাউজারের বার দেখায় না।
 */
class AndroidApp
{
    public const CUSTOMER_PACKAGE = 'android.customer_package';
    public const STAFF_PACKAGE = 'android.staff_package';
    public const FINGERPRINTS = 'android.fingerprints';

    /** com.shop.app — অক্ষর দিয়ে শুরু, অন্তত দুই অংশ */
    public static function validPackage(?string $v): bool
    {
        return (bool) preg_match('/^[a-zA-Z][a-zA-Z0-9_]*(\.[a-zA-Z][a-zA-Z0-9_]*)+$/', (string) $v);
    }

    /** "AB:CD:…" (৩২ বাইট) — ছোট হাতের বা কোলন ছাড়াও দিলে ঠিক করে নেয়; ভুল হলে null */
    public static function normalizeFingerprint(string $v): ?string
    {
        $hex = strtoupper(preg_replace('/[^0-9a-fA-F]/', '', preg_replace('/^\s*SHA-?256\s*:?/i', '', $v)));

        return strlen($hex) === 64 ? implode(':', str_split($hex, 2)) : null;
    }

    /** লেখার ঘর (প্রতি লাইনে একটা, কমা দিয়েও) থেকে ফিঙ্গারপ্রিন্টের তালিকা; ভুল লাইন বাদ */
    public static function parseFingerprints(?string $text): array
    {
        $out = [];
        foreach (preg_split('/[\r\n,;]+/', (string) $text) as $line) {
            if (trim($line) !== '' && ($fp = self::normalizeFingerprint($line))) {
                $out[$fp] = $fp;
            }
        }

        return array_values($out);
    }

    /** ভুল লাইন (দেখানোর জন্য) */
    public static function invalidFingerprintLines(?string $text): array
    {
        return array_values(array_filter(
            array_map('trim', preg_split('/[\r\n,;]+/', (string) $text)),
            fn ($l) => $l !== '' && self::normalizeFingerprint($l) === null
        ));
    }

    public static function packages(?SettingsRepository $s = null): array
    {
        $s ??= app(SettingsRepository::class);

        return array_values(array_unique(array_filter(
            [trim((string) $s->get(self::CUSTOMER_PACKAGE)), trim((string) $s->get(self::STAFF_PACKAGE))],
            fn ($p) => self::validPackage($p)
        )));
    }

    /** Digital Asset Links-এর statement; কিছু সেট না থাকলে খালি */
    public static function statements(?SettingsRepository $s = null): array
    {
        $s ??= app(SettingsRepository::class);
        $fps = self::parseFingerprints($s->get(self::FINGERPRINTS));
        if (! $fps) {
            return [];
        }

        return array_map(fn ($pkg) => [
            'relation' => ['delegate_permission/common.handle_all_urls'],
            'target' => ['namespace' => 'android_app', 'package_name' => $pkg, 'sha256_cert_fingerprints' => $fps],
        ], self::packages($s));
    }
}
