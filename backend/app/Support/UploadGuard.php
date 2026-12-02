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
        $head = strtolower((string) @file_get_contents($file->getRealPath(), false, null, 0, 1024));

        return str_contains($head, '<script') || str_contains($head, '<?php') || str_contains($head, '<svg') || str_contains($head, '<html');
    }
}
