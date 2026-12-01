<?php

namespace App\Support;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * অ্যাডমিনের rich text (প্রোডাক্ট বিবরণ, স্ট্যাটিক পেজ, ল্যান্ডিং টেক্সট) স্টোরফ্রন্টে যাওয়ার আগে পরিষ্কার করে।
 * শুধু ফরম্যাটিং ট্যাগ থাকে; <script>, onclick, javascript: লিংক ইত্যাদি বাদ — কোনো স্টাফ
 * অ্যাকাউন্ট হ্যাক হলেও কাস্টমারের ব্রাউজারে ক্ষতিকর কোড চলবে না (stored XSS)।
 */
class SafeHtml
{
    private static ?HtmlSanitizer $sanitizer = null;

    public static function clean(?string $html): ?string
    {
        if ($html === null || $html === '') {
            return $html;
        }

        self::$sanitizer ??= new HtmlSanitizer(
            (new HtmlSanitizerConfig)
                ->allowSafeElements()
                ->allowLinkSchemes(['https', 'http', 'mailto', 'tel'])
                ->allowMediaSchemes(['https', 'http'])
                ->allowRelativeLinks()
                ->allowRelativeMedias()
                ->forceAttribute('a', 'rel', 'noopener noreferrer')
                ->withMaxInputLength(200_000)
        );

        return self::$sanitizer->sanitize($html);
    }
}
