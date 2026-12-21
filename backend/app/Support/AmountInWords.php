<?php

namespace App\Support;

/** টাকার পরিমাণ কথায় (ইনভয়েসের জন্য): 12,345.50 → "Twelve thousand three hundred forty-five taka and fifty paisa only" — লাখ/কোটি ধরে */
class AmountInWords
{
    private const ONES = ['', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve',
        'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen'];

    private const TENS = ['', '', 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'];

    public static function taka(float $amount): string
    {
        $amount = round(abs($amount), 2);
        $taka = (int) floor($amount);
        $paisa = (int) round(($amount - $taka) * 100);
        $w = $taka === 0 ? 'zero' : self::words($taka);
        $out = $w.' taka'.($paisa > 0 ? ' and '.self::words($paisa).' paisa' : '').' only';

        return ucfirst($out);
    }

    private static function words(int $n): string
    {
        $parts = [];
        foreach ([[10000000, 'crore'], [100000, 'lakh'], [1000, 'thousand'], [100, 'hundred']] as [$size, $name]) {
            if ($n >= $size) {
                $parts[] = self::words(intdiv($n, $size)).' '.$name;
                $n %= $size;
            }
        }
        if ($n > 0) {
            $parts[] = $n < 20 ? self::ONES[$n] : self::TENS[intdiv($n, 10)].($n % 10 ? '-'.self::ONES[$n % 10] : '');
        }

        return implode(' ', $parts);
    }
}
