<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;

/** আপলোডে বিপজ্জনক ফাইল (SVG, HTML, স্ক্রিপ্ট) চেনা — নাম আর আসল কনটেন্ট দুটোই দেখে */
class UploadGuard
{
    private const EXT = ['svg', 'svgz', 'html', 'htm', 'xhtml', 'xml', 'js', 'mjs', 'php', 'phtml', 'phar', 'pht', 'php3', 'php4', 'php5', 'php7', 'php8', 'shtml', 'cgi', 'pl', 'py', 'sh', 'exe', 'bat', 'htaccess'];

    public static function dangerous(UploadedFile $file): bool
    {
        $ext = strtolower((string) $file->getClientOriginalExtension());
        $mime = strtolower((string) $file->getMimeType());
        if (in_array($ext, self::EXT, true) || str_contains($mime, 'svg') || str_contains($mime, 'html') || in_array($mime, ['text/xml', 'application/xml', 'application/xhtml+xml'], true)
            || str_contains($mime, 'javascript') || str_contains($mime, 'php') || str_contains($mime, 'x-sh')) {
            return true;
        }
        // সত্যিকারের ছবি (PNG/JPEG/GIF/WebP — PHP হেডার পড়ে চেনে): লেখা খোঁজা হয় না। Canva/AI-র ছবিতে শুরুতেই
        // XMP/C2PA metadata থাকে, তাতে লেখা মিলে আসল ছবি আটকে যেত (মালিকের অভিযোগ 2026-12-12)। এগুলো ছবি হিসেবেই সার্ভ হয়।
        if (self::isRasterImage($file->getRealPath(), $mime)) {
            return false;
        }
        $head = strtolower((string) @file_get_contents($file->getRealPath(), false, null, 0, 1024));
        foreach (['<script', '<?php', '<svg', '<html'] as $needle) {
            if (str_contains($head, $needle)) {
                \Illuminate\Support\Facades\Log::channel('security')->warning('Upload blocked', ['name' => $file->getClientOriginalName(), 'mime' => $mime, 'found' => $needle]);

                return true;
            }
        }

        return false;
    }

    private static function isRasterImage(string $path, string $mime): bool
    {
        $types = [IMAGETYPE_PNG => 'image/png', IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_GIF => 'image/gif', IMAGETYPE_WEBP => 'image/webp'];
        $info = @getimagesize($path);

        return is_array($info) && isset($types[$info[2]]) && $types[$info[2]] === $mime && $info[0] > 0 && $info[1] > 0;
    }
}
