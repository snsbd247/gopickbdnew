<?php

namespace App\Support;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;

/** QR কোড → ছোট SVG (বাইরের কোনো সার্ভিসে কিছু যায় না)। 2-step login, মেম্বারশিপ কার্ড, প্রিন্ট। */
class Qr
{
    public static function svg(string $text, int $px = 180): string
    {
        $m = Encoder::encode($text, ErrorCorrectionLevel::M())->getMatrix();
        $n = $m->getWidth();
        $d = '';
        for ($y = 0; $y < $n; $y++) {
            for ($x = 0; $x < $n; $x++) {
                if ($m->get($x, $y) !== 1) {
                    continue;
                }
                $w = 1;
                while ($x + $w < $n && $m->get($x + $w, $y) === 1) {
                    $w++;
                }
                $d .= 'M'.($x + 4).' '.($y + 4).'h'.$w.'v1h-'.$w.'z';
                $x += $w;
            }
        }
        $s = $n + 8; // চারপাশে ৪ ঘর ফাঁকা

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$s.' '.$s.'" width="'.$px.'" height="'.$px.'" shape-rendering="crispEdges" role="img" aria-label="QR code"><rect width="'.$s.'" height="'.$s.'" fill="#fff"/><path d="'.$d.'" fill="#000"/></svg>';
    }
}
