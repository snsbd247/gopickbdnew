<?php

namespace App\Filament\Vendor;

use App\Models\Vendor;

/** ভেন্ডর প্যানেলে লগইন করা ভেন্ডর (ফেজ ১৫) */
class CurrentVendor
{
    public static function get(): ?Vendor
    {
        $u = auth()->user();

        return $u && $u->isVendor() ? $u->vendor : null;
    }

    public static function id(): int
    {
        return (int) (self::get()?->id ?? 0); // ০ = কিছুই মিলবে না
    }

    public static function approved(): bool
    {
        return (bool) self::get()?->isApproved();
    }
}
