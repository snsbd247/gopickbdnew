<?php

namespace App\Services\Security;

/** Authenticator অ্যাপের ৬ অঙ্কের কোড (RFC 6238: SHA-1, ৩০ সেকেন্ড) — Google/Microsoft Authenticator, Authy সবগুলোয় চলে */
class Totp
{
    private const ABC = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public const STEP = 30;

    public static function secret(int $bytes = 20): string
    {
        $bits = '';
        foreach (str_split(random_bytes($bytes)) as $c) {
            $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(fn ($b) => self::ABC[bindec(str_pad($b, 5, '0'))], str_split($bits, 5)));
    }

    private static function decode(string $base32): string
    {
        $bits = '';
        foreach (str_split(strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $base32))) as $c) {
            $bits .= str_pad(decbin((int) strpos(self::ABC, $c)), 5, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(fn ($b) => chr(bindec($b)), array_filter(str_split($bits, 8), fn ($b) => strlen($b) === 8)));
    }

    public static function at(string $secret, int $step): string
    {
        $h = hash_hmac('sha1', pack('J', $step), self::decode($secret), true);
        $o = ord($h[19]) & 0xF;
        $n = (unpack('N', substr($h, $o, 4))[1] & 0x7FFFFFFF) % 1000000;

        return str_pad((string) $n, 6, '0', STR_PAD_LEFT);
    }

    /** কোড ঠিক হলে তার ধাপ (ঘড়ি ৩০ সেকেন্ড আগে-পরে চলে), নইলে null। $after = শেষ ব্যবহার করা ধাপ */
    public static function verify(string $secret, string $code, int $after = 0): ?int
    {
        $code = preg_replace('/\D/', '', $code);
        $now = intdiv(now()->getTimestamp(), self::STEP);
        foreach ([$now, $now - 1, $now + 1] as $s) {
            if ($s > $after && strlen($code) === 6 && hash_equals(self::at($secret, $s), $code)) {
                return $s;
            }
        }

        return null;
    }
}
